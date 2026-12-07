<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Stay;
use App\Entity\Volunteer;
use App\Entity\VolunteerAccount;
use App\Form\PortalJoinFormType;
use App\Form\PortalPasswordFormType;
use App\Form\PortalSectionFormType;
use App\Portal\PortalStep;
use App\Repository\VolunteerAccountRepository;
use App\Repository\VolunteerRepository;
use App\Volunteer\VolunteerProfileWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Intl\Countries;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * The volunteer portal (ADR 0052), which owns the site's root (ADR 0053): a
 * public sign-up at /join, then the volunteer's own profile at /profile, one
 * short page at a time.
 *
 * Every signed-in action takes the volunteer from the account, never from
 * the URL, so nobody can reach another volunteer's record. Route names start
 * with `portal_`, never `volunteer_`, which RouteSmokeTest reads as a
 * volunteer id.
 */
#[Route(name: 'portal_')]
final class PortalController extends AbstractController
{
    /** What /profile counts towards "complete": the profile nudge's fields, plus a stay. */
    private const array CHECKLIST_LABELS = [
        'nationality' => 'Nationality',
        'countryOfResidence' => 'Country you live in',
        'dateOfBirth' => 'Date of birth',
        'emergencyContacts' => 'Emergency contacts',
        'profession' => 'Profession or studies',
        'interests' => 'What you would like to work on',
        'skills' => 'Skills you can bring',
        'stay' => 'Your planned dates',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VolunteerAccountRepository $accounts,
        private readonly VolunteerRepository $volunteers,
        private readonly VolunteerProfileWriter $profileWriter,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly Security $security,
        #[Autowire(service: 'limiter.portal_join')]
        private readonly RateLimiterFactoryInterface $joinLimiter,
    ) {}

    /**
     * The site's front door is the volunteers' (ADR 0053): straight to their
     * profile once signed in, to the sign-up otherwise. Staff work under
     * /admin.
     */
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute($this->getUser() instanceof VolunteerAccount ? 'portal_profile' : 'portal_join');
    }

    #[Route('/join', name: 'join', methods: ['GET', 'POST'])]
    public function join(Request $request, #[MapQueryParameter] ?string $country = null): Response
    {
        if ($this->getUser() instanceof VolunteerAccount) {
            return $this->redirectToRoute('portal_profile');
        }

        // The first step is where the applicant lives; malformed is a 400 (ADR 0023).
        if (null === $country) {
            $preferred = PortalJoinFormType::preferredCountries($this->volunteers->mostCommonCountriesOfResidence());

            return $this->render('portal/join_country.html.twig', [
                'preferred' => array_combine($preferred, array_map(Countries::getName(...), $preferred)),
                'countries' => Countries::getNames(),
            ]);
        }
        if (!Countries::exists($country)) {
            throw new BadRequestHttpException(sprintf('"%s" is not a country code.', $country));
        }
        if (\in_array($country, PortalJoinFormType::LOCAL_COUNTRIES, true)) {
            return $this->render('portal/join_local.html.twig', ['countryName' => Countries::getName($country)]);
        }

        $volunteer = new Volunteer();
        $volunteer->setCountryOfResidence($country);
        $form = $this->createForm(PortalJoinFormType::class, $volunteer);
        $form->handleRequest($request);
        $emailKnown = false;

        if ($form->isSubmitted() && $form->isValid()) {
            $email = (string) $volunteer->getEmail();

            // Consumed before the known-email check: the refusal says which
            // addresses UCESCO holds, so asking is what gets rationed.
            if (!$this->joinLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $form->addError(new FormError('Too many sign-ups from this connection. Please try again in an hour.'));
            } elseif ($this->accounts->isEmailKnown($email)) {
                $emailKnown = true;
                $form->get('email')->addError(new FormError('This email is already known.'));
            } else {
                $account = new VolunteerAccount($volunteer, $email);
                $volunteer->setEmail($account->getEmail());
                $plainPassword = $form->get('plainPassword')->getData();
                $account->setPassword($this->passwordHasher->hashPassword($account, \is_string($plainPassword) ? $plainPassword : ''));
                // A calendar day in Nairobi time (ADR 0024).
                $volunteer->acknowledgePrivacyNotice(new \DateTimeImmutable('today'));

                $this->entityManager->persist($volunteer);
                $this->entityManager->persist($account);
                $this->entityManager->flush();

                $this->security->login($account, 'form_login', 'portal');
                $this->addFlash('success', sprintf('Welcome, %s! Your account is ready. Fill in the pages below at your own pace: each one is saved when you continue, and you can come back any time with your email and password.', $volunteer->getFirstName()));

                return $this->redirectToRoute('portal_section', ['step' => PortalStep::About->value]);
            }
        }

        return $this->render('portal/join.html.twig', [
            'form' => $form,
            'emailKnown' => $emailKnown,
            'country' => $country,
            'countryName' => Countries::getName($country),
        ]);
    }

    #[Route('/privacy', name: 'privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('portal/privacy.html.twig');
    }

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() instanceof VolunteerAccount) {
            return $this->redirectToRoute('portal_profile');
        }

        return $this->render('portal/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new \LogicException('The portal firewall intercepts this route.');
    }

    #[Route('/profile', name: 'profile', methods: ['GET'])]
    public function profile(): Response
    {
        $account = $this->account();
        $volunteer = $account->getVolunteer();

        $missing = $volunteer->missingChecklistItems();
        $sectionsDone = [];
        foreach (PortalStep::cases() as $step) {
            $sectionsDone[$step->value] = match ($step) {
                PortalStep::Stay => !$volunteer->getStays()->isEmpty(),
                // Optional pages: done once anything is in them, else "Optional".
                PortalStep::Social => [] !== array_filter(
                    [$volunteer->getInstagram(), $volunteer->getFacebook(), $volunteer->getTwitter(), $volunteer->getTiktok(), $volunteer->getLinkedin()],
                    static fn(?string $handle): bool => null !== $handle && '' !== $handle,
                ),
                PortalStep::Photo => null !== $volunteer->getPhoto(),
                default => [] === array_intersect($step->fields(), $missing),
            };
        }

        return $this->render('portal/profile.html.twig', [
            'account' => $account,
            'volunteer' => $volunteer,
            'steps' => PortalStep::cases(),
            'sectionsDone' => $sectionsDone,
            'missing' => array_map(static fn(string $field): string => self::CHECKLIST_LABELS[$field] ?? $field, $missing),
            'percentComplete' => (int) round(100 * (\count(self::CHECKLIST_LABELS) - \count($missing)) / \count(self::CHECKLIST_LABELS)),
            'stay' => $this->firstStay($volunteer),
        ]);
    }

    #[Route('/profile/{step}', name: 'section', methods: ['GET', 'POST'], requirements: ['step' => '[a-z]+'])]
    public function section(Request $request, string $step): Response
    {
        $portalStep = PortalStep::tryFrom($step) ?? throw $this->createNotFoundException(sprintf('There is no "%s" page.', $step));
        $account = $this->account();
        $volunteer = $account->getVolunteer();

        $form = $this->createForm(PortalSectionFormType::class, $volunteer, ['step' => $portalStep]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->applyUnmapped($form, $volunteer)) {
            $volunteer->touch();
            $account->markProfileUpdated();
            $this->entityManager->flush();

            $next = $portalStep->next();
            if ('finish' === $request->request->get('_action') || null === $next) {
                $this->addFlash('success', 'Saved. You can come back and add more at any time.');

                return $this->redirectToRoute('portal_profile');
            }

            $this->addFlash('success', sprintf('“%s” saved.', $portalStep->label()));

            return $this->redirectToRoute('portal_section', ['step' => $next->value]);
        }

        return $this->render('portal/section.html.twig', [
            'form' => $form,
            'step' => $portalStep,
            'steps' => PortalStep::cases(),
            'volunteer' => $volunteer,
            'stay' => $this->firstStay($volunteer),
        ]);
    }

    #[Route('/password', name: 'password', methods: ['GET', 'POST'])]
    public function password(Request $request): Response
    {
        $account = $this->account();
        $form = $this->createForm(PortalPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newPassword = $form->get('newPassword')->getData();
            $account->setPassword($this->passwordHasher->hashPassword($account, \is_string($newPassword) ? $newPassword : ''));
            $this->entityManager->flush();
            // The session's copy of the hash would no longer match and sign the
            // volunteer out on the next request; log in again with the new one.
            $this->security->login($account, 'form_login', 'portal');

            $this->addFlash('success', 'Your password was changed.');

            return $this->redirectToRoute('portal_profile');
        }

        return $this->render('portal/password.html.twig', ['form' => $form]);
    }

    /** The volunteer's stay to show, newest first, or null before they have one. */
    private function firstStay(Volunteer $volunteer): ?Stay
    {
        $stay = $volunteer->getStays()->first();

        return false === $stay ? null : $stay;
    }

    private function account(): VolunteerAccount
    {
        $account = $this->getUser();
        if (!$account instanceof VolunteerAccount) {
            throw $this->createAccessDeniedException();
        }

        return $account;
    }

    /**
     * The fields the form doesn't map itself: the sensitive-data consent, the
     * photo and the first stay. False, with a form error
     * already added, when one of them can't be saved.
     *
     * @param FormInterface<covariant mixed> $form
     */
    private function applyUnmapped(FormInterface $form, Volunteer $volunteer): bool
    {
        if ($form->has('photo') && !$this->profileWriter->applyPhoto($form, $volunteer)) {
            return false;
        }

        if ($form->has('stay') && !$this->applyFirstStay($form->get('stay'), $volunteer)) {
            return false;
        }

        // DPA s.49(1) and s.32(2): no consent, no gender or emergency contacts.
        // Withdrawing it deletes both, whichever page it is unticked on.
        if ($form->has('sensitiveDataConsent')) {
            true === $form->get('sensitiveDataConsent')->getData()
                ? $volunteer->giveSensitiveDataConsent(new \DateTimeImmutable('today'))
                : $volunteer->withdrawSensitiveDataConsent();
        }

        return true;
    }

    /**
     * The volunteer's first stay, declared by themselves (ADR 0052): attached
     * unconfirmed, and only while they have none. Every later stay, and every
     * change to this one, is UCESCO's.
     *
     * @param FormInterface<covariant mixed> $stayForm
     */
    private function applyFirstStay(FormInterface $stayForm, Volunteer $volunteer): bool
    {
        $submitted = $stayForm->getData();
        if (!$submitted instanceof Stay) {
            return true;
        }

        if (!$volunteer->getStays()->isEmpty()) {
            $stayForm->addError(new FormError('Your stay is already recorded. Contact the Volunteer Manager to change it.'));

            return false;
        }

        $stay = Stay::declaredByVolunteer()
            ->setBranch($submitted->getBranch())
            ->setStartDate($submitted->getStartDate())
            ->setEndDate($submitted->getEndDate())
            ->setVolunteer($volunteer);
        $this->entityManager->persist($stay);

        return true;
    }
}
