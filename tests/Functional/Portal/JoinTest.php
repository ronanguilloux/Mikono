<?php

declare(strict_types=1);

namespace App\Tests\Functional\Portal;

use App\Entity\VolunteerAccount;
use App\Factory\VolunteerAccountFactory;
use App\Factory\VolunteerFactory;
use App\Repository\VolunteerAccountRepository;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The public sign-up at /join (ADR 0052). The breached-password check is off
 * in the test env (config/packages/validator.yaml), so it is not exercised
 * here; the join rate limit is inert in tests by design.
 */
#[ResetDatabase]
final class JoinTest extends WebTestCase
{
    private const string PASSWORD = 'a long enough sentence';

    #[Test]
    public function theJoinPageIsPublicAndShowsThePrivacyNotice(): void
    {
        $client = static::createClient();
        $client->request('GET', '/join');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'How UCESCO uses your information');
        // The Volunteer Manager's own number is for signed-in volunteers only.
        self::assertStringNotContainsString('254700000000', (string) $client->getResponse()->getContent());
        // No staff navigation for a visitor.
        self::assertSelectorNotExists('a[href="/admin/volunteers"]');
    }

    #[Test]
    public function theFullPrivacyNoticeIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/privacy');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Privacy notice for volunteers');
    }

    #[Test]
    public function theMinimumCreatesAnAccountAndSignsTheVolunteerIn(): void
    {
        $client = static::createClient();

        $this->join($client, 'Amani', 'Amani.Wanjiru@Example.org');

        self::assertResponseRedirects('/profile/about');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'About you');
        self::assertSelectorTextContains('body', 'Welcome, Amani!');

        $account = $this->accounts()->findOneBy(['email' => 'amani.wanjiru@example.org']);
        self::assertInstanceOf(VolunteerAccount::class, $account);
        self::assertNotSame(self::PASSWORD, $account->getPassword());
        $volunteer = $account->getVolunteer();
        self::assertSame('Amani', $volunteer->getFirstName());
        self::assertSame('amani.wanjiru@example.org', $volunteer->getEmail());
        self::assertSame('FR', $volunteer->getCountryOfResidence());
        self::assertEquals(new \DateTimeImmutable('today'), $volunteer->getPrivacyNoticeAcknowledgedAt());
        self::assertNull($volunteer->getSensitiveDataConsentAt());
        // Nobody on the staff added this record.
        self::assertNull($volunteer->getCreatedBy());
        self::assertNull($account->getReviewedAt());
    }

    #[Test]
    public function aShortPasswordIsRefused(): void
    {
        $client = static::createClient();

        $this->join($client, 'Amani', 'amani@example.org', password: 'too short');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Use at least 15 characters');
        self::assertSame(0, $this->accounts()->count([]));
    }

    #[Test]
    public function thePrivacyNoticeMustBeAcknowledged(): void
    {
        $client = static::createClient();

        $this->join($client, 'Amani', 'amani@example.org', acknowledge: false);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please read how UCESCO uses your information');
        self::assertSame(0, $this->accounts()->count([]));
    }

    #[Test]
    public function anEmailThatAlreadyLogsSomeoneInIsRefused(): void
    {
        $client = static::createClient();
        VolunteerAccountFactory::createOne(['email' => 'amani@example.org']);

        $this->join($client, 'Amani', 'AMANI@example.org');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This email is already known to UCESCO.');
        self::assertSelectorExists('a[href="/login"]');
        self::assertSelectorExists('a[href="mailto:volunteer@ucesco.org"]');
        self::assertStringNotContainsString('254700000000', (string) $client->getResponse()->getContent());
        self::assertSame(1, $this->accounts()->count([]));
    }

    #[Test]
    public function anEmailOnAnyVolunteerRecordIsRefusedToo(): void
    {
        $client = static::createClient();
        // An imported record nobody has claimed: linking to it would need
        // proof the visitor owns the address.
        VolunteerFactory::createOne(['email' => ' Legacy@Example.org']);

        $this->join($client, 'Someone', 'legacy@example.org');

        self::assertSelectorTextContains('body', 'This email is already known to UCESCO.');
        self::assertSame(0, $this->accounts()->count([]));
    }

    #[Test]
    public function aForgedInternalFieldIsRejected(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/join?country=FR');
        $token = $crawler->filter('input[name="portal_join_form[_token]"]')->attr('value');

        $client->request('POST', '/join?country=FR', ['portal_join_form' => [
            'firstName' => 'Amani',
            'email' => 'amani@example.org',
            'plainPassword' => self::PASSWORD,
            'privacyNotice' => '1',
            'notes' => 'written by the visitor',
            '_token' => $token,
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This form should not contain extra fields.');
        self::assertSame(0, $this->accounts()->count([]));
    }

    #[Test]
    public function theFirstStepAsksWhereTheApplicantLives(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(3, ['countryOfResidence' => 'DE']);
        VolunteerFactory::createMany(2, ['countryOfResidence' => 'KE']);
        VolunteerFactory::createOne(['countryOfResidence' => 'FR']);
        $crawler = $client->request('GET', '/join');

        self::assertResponseIsSuccessful();
        // Kenya and Uganda first, then the most common, then the full list.
        $options = $crawler->filter('select[name="country"] option[value!=""]')->extract(['value']);
        self::assertSame(['KE', 'UG', 'DE', 'FR'], \array_slice($options, 0, 4));
        self::assertSelectorNotExists('input[name="portal_join_form[plainPassword]"]');

        $client->submit($crawler->selectButton('Continue')->form(['country' => 'FR']));

        self::assertSelectorExists('input[name="portal_join_form[plainPassword]"]');
        self::assertSelectorTextContains('body', 'You live in France');
    }

    #[Test]
    public function residentsOfKenyaAndUgandaApplyInPersonOrByEmail(): void
    {
        $client = static::createClient();

        foreach (['KE' => 'Kenya', 'UG' => 'Uganda'] as $code => $name) {
            $client->request('GET', '/join?country=' . $code);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Volunteering from ' . $name);
            self::assertSelectorExists('a[href="mailto:info@ucesco.org"]');
            self::assertSelectorNotExists('form[name="portal_join_form"]');
        }
    }

    #[Test]
    public function aForgedSignUpFromKenyaCreatesNothing(): void
    {
        $client = static::createClient();

        $client->request('POST', '/join?country=KE', ['portal_join_form' => [
            'firstName' => 'Amani',
            'email' => 'amani@example.org',
            'plainPassword' => self::PASSWORD,
            'privacyNotice' => '1',
        ]]);

        self::assertSelectorExists('a[href="mailto:info@ucesco.org"]');
        self::assertSame(0, $this->accounts()->count([]));
    }

    #[Test]
    public function anUnknownCountryCodeIsABadRequest(): void
    {
        $client = static::createClient();
        $client->request('GET', '/join?country=XX');

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function aSignedInVolunteerIsSentToTheirProfile(): void
    {
        $client = static::createClient();
        $client->loginUser(VolunteerAccountFactory::createOne(), 'portal');

        $client->request('GET', '/join');

        self::assertResponseRedirects('/profile');
    }

    private function join(KernelBrowser $client, string $firstName, string $email, string $password = self::PASSWORD, bool $acknowledge = true): void
    {
        $crawler = $client->request('GET', '/join?country=FR');
        $form = $crawler->selectButton('Create my account')->form([
            'portal_join_form[firstName]' => $firstName,
            'portal_join_form[email]' => $email,
            'portal_join_form[plainPassword]' => $password,
        ]);
        if ($acknowledge) {
            $checkbox = $form['portal_join_form[privacyNotice]'];
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $checkbox->tick();
        }
        $client->submit($form);
    }

    private function accounts(): VolunteerAccountRepository
    {
        $repository = static::getContainer()->get(VolunteerAccountRepository::class);
        self::assertInstanceOf(VolunteerAccountRepository::class, $repository);

        return $repository;
    }
}
