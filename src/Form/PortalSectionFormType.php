<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Skill;
use App\Entity\Source;
use App\Entity\Volunteer;
use App\Enum\Gender;
use App\Portal\PortalStep;
use App\Repository\SkillRepository;
use App\Repository\SourceRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Valid;

/**
 * One page of a volunteer's own profile on the portal (ADR 0052): only the
 * fields PortalStep lists for it, labelled in the second person, without the
 * staff form's "Manage" links. The constraints and the empty_data rules match
 * VolunteerFormType's.
 *
 * Fields no step lists (notes, supervisor, driveFolderUrl, legacyRecord) are
 * never added, so a POST carrying them fails with "extra fields".
 *
 * @extends AbstractType<Volunteer>
 */
final class PortalSectionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $step = $options['step'];
        \assert($step instanceof PortalStep);
        $volunteer = $builder->getData();
        \assert($volunteer instanceof Volunteer);

        foreach ($step->fields() as $field) {
            $this->addField($builder, $field, $volunteer);
        }

        // The first stay, while the volunteer has none (ADR 0052). Unmapped:
        // the controller attaches it, so a volunteer can never reach a stay
        // that already exists through this form.
        if (PortalStep::Stay === $step && $volunteer->getStays()->isEmpty()) {
            $builder->add('stay', StayFormType::class, [
                'mapped' => false,
                'required' => false,
                'for_volunteer' => true,
                'label' => false,
                // Left blank, the sub-form gives null and nothing is created;
                // half filled, the Stay's own constraints name what's missing.
                'constraints' => [new Valid()],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Volunteer::class]);
        $resolver->setRequired('step');
        $resolver->setAllowedTypes('step', PortalStep::class);
    }

    /** @param FormBuilderInterface<Volunteer|null> $builder */
    private function addField(FormBuilderInterface $builder, string $field, Volunteer $volunteer): void
    {
        $why = static fn(string $reason): string => 'Why we ask: ' . $reason;

        match ($field) {
            // Optional — see ADR 0014. No 'empty_data', like every optional
            // field here: a blank submission stores null, not ''.
            'lastName' => $builder->add('lastName', TextType::class, [
                'required' => false,
                'label' => 'Last name',
                'attr' => ['autocomplete' => 'family-name'],
            ]),
            // Day, month and year boxes rather than a date picker that opens
            // on today: nobody should scroll back thirty years on a phone.
            'dateOfBirth' => $builder->add('dateOfBirth', DateType::class, [
                'required' => false,
                'widget' => 'text',
                'input' => 'datetime_immutable',
                'label' => 'Date of birth',
                'help' => 'For example 27 3 1998.',
            ]),
            'nationality' => $builder->add('nationality', CountryType::class, [
                'required' => false,
                'placeholder' => '—',
                'label' => 'Nationality',
            ]),
            'countryOfResidence' => $builder->add('countryOfResidence', CountryType::class, [
                'required' => false,
                'placeholder' => '—',
                'label' => 'Country you live in',
                'attr' => ['autocomplete' => 'country'],
            ]),
            'phone' => $builder->add('phone', TelType::class, [
                'required' => false,
                'label' => 'Phone (WhatsApp if you have it)',
                'help' => 'With the country code, for example +44 7700 900123.',
                'attr' => ['autocomplete' => 'tel'],
            ]),
            // Unmapped: the controller turns it into the dated consent, and
            // clears gender and emergency contacts when it is withdrawn
            // (DPA s.49(1), s.32(2)). Shown ticked once given.
            'sensitiveDataConsent' => $builder->add('sensitiveDataConsent', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'data' => $volunteer->hasSensitiveDataConsent(),
                'label' => 'I agree that UCESCO may keep my gender and my emergency contacts, and that staff may read them through an AI assistant that processes data outside Kenya.',
                'help' => 'Kenyan law treats both as sensitive. You can leave them empty, or untick this later: they are then deleted.',
            ]),
            'gender' => $builder->add('gender', EnumType::class, [
                'class' => Gender::class,
                'required' => false,
                'placeholder' => '—',
                'label' => 'Gender',
                'choice_label' => static fn(Gender $gender): string => $gender->label(),
                'help' => $why('to pair volunteers who share accommodation.'),
                'row_attr' => ['data-consent-gate-target' => 'field'],
            ]),
            'emergencyContacts' => $builder->add('emergencyContacts', TextareaType::class, [
                'required' => false,
                'label' => 'Emergency contacts',
                'help' => $why('so UCESCO can reach someone close to you if you are hurt or ill. Name, relationship and phone number, one contact per line.'),
                'attr' => ['rows' => 4],
                'row_attr' => ['data-consent-gate-target' => 'field'],
            ]),
            'pickupAirport' => $builder->add('pickupAirport', TextType::class, [
                'required' => false,
                'label' => 'Airport you arrive at',
                'help' => 'If you need UCESCO to pick you up.',
            ]),
            'accommodationPreference' => $builder->add('accommodationPreference', TextType::class, [
                'required' => false,
                'label' => 'Accommodation you would like',
                'help' => 'For example host family, shared volunteer house, or your own arrangement.',
            ]),
            'accommodationAddress' => $builder->add('accommodationAddress', TextType::class, [
                'required' => false,
                'label' => 'Where you will stay, if you already know',
            ]),
            'profession' => $builder->add('profession', TextType::class, ['required' => false, 'label' => 'Profession or studies']),
            'employer' => $builder->add('employer', TextType::class, ['required' => false, 'label' => 'Employer']),
            'education' => $builder->add('education', TextType::class, ['required' => false, 'label' => 'School or university']),
            'skills' => $builder->add('skills', EntityType::class, [
                'class' => Skill::class,
                'choice_label' => 'name',
                'query_builder' => static fn(SkillRepository $skills): QueryBuilder => $skills->createOrderedByNameQueryBuilder(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'label' => 'Skills you can bring',
                'help' => 'Tick every one that applies.',
            ]),
            'skillsDescription' => $builder->add('skillsDescription', TextareaType::class, [
                'required' => false,
                'label' => 'Your skills, in your own words',
            ]),
            'experienceWithChildren' => $builder->add('experienceWithChildren', ChoiceType::class, [
                'required' => false,
                'label' => 'Have you volunteered with children before?',
                'choices' => ['Yes' => true, 'No' => false],
                'placeholder' => '—',
            ]),
            'motivation' => $builder->add('motivation', TextareaType::class, ['required' => false, 'label' => 'Why UCESCO?']),
            'interests' => $builder->add('interests', TextareaType::class, [
                'required' => false,
                'label' => 'What would you like to work on?',
                'help' => 'Please don\'t include health, religion or ethnicity.',
            ]),
            'hobbies' => $builder->add('hobbies', TextareaType::class, ['required' => false, 'label' => 'Hobbies']),
            'freeTimeActivities' => $builder->add('freeTimeActivities', TextareaType::class, [
                'required' => false,
                'label' => 'What would you like to do in your free time here?',
            ]),
            'favouriteFood' => $builder->add('favouriteFood', TextType::class, ['required' => false, 'label' => 'Favourite food']),
            'sources' => $builder->add('sources', EntityType::class, [
                'class' => Source::class,
                'choice_label' => 'name',
                'query_builder' => static fn(SourceRepository $sources): QueryBuilder => $sources->createOrderedByNameQueryBuilder(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'label' => 'How did you hear about UCESCO?',
                'help' => 'Tick every one that applies.',
            ]),
            'instagram' => $builder->add('instagram', TextType::class, ['required' => false, 'label' => 'Instagram']),
            'facebook' => $builder->add('facebook', TextType::class, ['required' => false, 'label' => 'Facebook']),
            'twitter' => $builder->add('twitter', TextType::class, ['required' => false, 'label' => 'Twitter / X']),
            'tiktok' => $builder->add('tiktok', TextType::class, ['required' => false, 'label' => 'TikTok']),
            'linkedin' => $builder->add('linkedin', TextType::class, ['required' => false, 'label' => 'LinkedIn']),
            // Unmapped and never shown back in full: the controller encrypts it
            // (ADR 0033), and a blank box keeps the number already on file.
            'passportNumber' => $builder->add('passportNumber', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Passport number',
                'help' => $why('UCESCO registers volunteers with the authorities and books airport pickups. It is stored encrypted.'),
                'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false'],
                'constraints' => [
                    new Length(max: 20),
                    new Regex(pattern: '/^[A-Za-z0-9 ]*$/', message: 'A passport number has letters and digits only.'),
                ],
            ]),
            'passportExpiresOn' => $builder->add('passportExpiresOn', DateType::class, [
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Passport expiry date',
            ]),
            // Unmapped: re-encoded before it becomes a VolunteerPhoto (ADR 0032).
            // Listing the types in `accept` makes iOS convert HEIC to JPEG.
            'photo' => $builder->add('photo', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => null === $volunteer->getPhoto() ? 'A photo of you' : 'Replace your photo',
                'help' => $why('so the team recognises you on arrival. A clear picture of your face.'),
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'constraints' => [
                    new Image(
                        maxSize: '10M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Upload a JPEG, PNG or WebP picture.',
                        maxPixels: 25_000_000,
                    ),
                ],
            ]),
            default => throw new \LogicException(sprintf('PortalStep lists "%s", which PortalSectionFormType does not know.', $field)),
        };
    }
}
