<?php

declare(strict_types=1);

namespace App\Tests\Functional\Portal;

use App\Entity\Stay;
use App\Entity\Volunteer;
use App\Entity\VolunteerAccount;
use App\Enum\Gender;
use App\Factory\BranchFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerAccountFactory;
use App\Factory\VolunteerFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A volunteer's own profile under /my (ADR 0052): the section pages, the
 * consent rule, the fields kept for UCESCO, the first stay, the password, and the wall
 * between the portal and the staff screens.
 */
#[ResetDatabase]
final class ProfileTest extends WebTestCase
{
    #[Test]
    public function aVolunteerLogsInWithTheirEmailAndPassword(): void
    {
        $client = static::createClient();
        VolunteerAccountFactory::createOne(['email' => 'amani@example.org']);

        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Log in')->form([
            '_username' => 'amani@example.org',
            '_password' => VolunteerAccountFactory::PLAIN_PASSWORD,
        ]));

        self::assertResponseRedirects('/profile');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Your profile is');
        // The Volunteer Manager's contact, for signed-in volunteers only.
        self::assertSelectorTextContains('body', 'Questions? Contact Test Manager');
        self::assertSelectorExists('a[href="https://wa.me/254700000000"]');
        // And no staff navigation.
        self::assertSelectorNotExists('a[href="/admin/volunteers"]');
    }

    #[Test]
    public function theAboutPageOffersDateListsAndTheMostCommonCountriesFirst(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(3, ['countryOfResidence' => 'DE']);
        VolunteerFactory::createMany(2, ['countryOfResidence' => 'FR']);
        $this->signIn($client);

        $crawler = $client->request('GET', '/profile/about');

        $years = $crawler->filter('select[name="portal_section_form[dateOfBirth][year]"] option[value!=""]');
        self::assertSame((string) ((int) date('Y') - 7), $years->first()->attr('value'));
        self::assertSame('1945', $years->last()->attr('value'));
        self::assertSame('March', $crawler->filter('select[name="portal_section_form[dateOfBirth][month]"] option[value="3"]')->text());

        foreach (['nationality', 'countryOfResidence', 'phone][region'] as $field) {
            $options = $crawler->filter(sprintf('select[name="portal_section_form[%s]"] option[value!=""]', $field));
            self::assertSame(['KE', 'UG', 'DE', 'FR'], \array_slice($options->extract(['value']), 0, 4), $field);
        }
    }

    #[Test]
    public function theAboutPageSavesItsFieldsAndMovesOn(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $before = $account->getProfileUpdatedAt();

        $this->submitStep($client, 'about', [
            'lastName' => 'Wanjiru',
            'dateOfBirth' => ['day' => '27', 'month' => '3', 'year' => '1998'],
            'nationality' => 'KE',
            'sensitiveDataConsent' => '1',
            'gender' => 'female',
        ]);

        self::assertResponseRedirects('/profile/contact');
        $volunteer = $this->reload($account)->getVolunteer();
        self::assertSame('Wanjiru', $volunteer->getLastName());
        self::assertEquals(new \DateTimeImmutable('1998-03-27'), $volunteer->getDateOfBirth());
        self::assertSame('KE', $volunteer->getNationality());
        self::assertSame(Gender::Female, $volunteer->getGender());
        self::assertEquals(new \DateTimeImmutable('today'), $volunteer->getSensitiveDataConsentAt());
        // A volunteer's own edit carries no staff author (ADR 0043, ADR 0052).
        self::assertNull($volunteer->getUpdatedBy());
        // Stored to the second, so compare seconds.
        self::assertGreaterThanOrEqual($before->getTimestamp(), $this->reload($account)->getProfileUpdatedAt()->getTimestamp());
    }

    #[Test]
    public function thePhoneIsACountryCodeThenANumberStoredInInternationalFormat(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $account->getVolunteer()->setCountryOfResidence('KE')->setPhone(null);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $crawler = $client->request('GET', '/profile/about');
        // Preselected from where the volunteer lives.
        self::assertSame('KE', $crawler->filter('select[name="portal_section_form[phone][region]"] option[selected]')->attr('value'));
        self::assertSame('Kenya (+254)', $crawler->filter('select[name="portal_section_form[phone][region]"] option[value="KE"]')->text());

        $this->submitStep($client, 'about', ['phone' => ['region' => 'KE', 'number' => '0712 345678']]);

        self::assertResponseRedirects('/profile/contact');
        self::assertSame('+254 712 345678', $this->reload($account)->getVolunteer()->getPhone());
    }

    #[Test]
    public function aPhoneWithNoCountryCodeIsRefused(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $account->getVolunteer()->setPhone(null);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->submitStep($client, 'about', ['phone' => ['region' => '', 'number' => '0712 345678']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Pick the country code, then the number');
        self::assertNull($this->reload($account)->getVolunteer()->getPhone());
    }

    #[Test]
    public function movingToKenyaOrUgandaIsRefusedAsAtSignUp(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $account->getVolunteer()->setCountryOfResidence('FR')->setPhone(null);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach (['KE', 'UG'] as $country) {
            $this->submitStep($client, 'about', ['countryOfResidence' => $country]);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('body', 'info@ucesco.org');
            self::assertSame('FR', $this->reload($account)->getVolunteer()->getCountryOfResidence());
        }
    }

    #[Test]
    public function aRecordAlreadyInKenyaStillSaves(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $account->getVolunteer()->setCountryOfResidence('KE')->setPhone(null);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->submitStep($client, 'about', ['countryOfResidence' => 'KE', 'lastName' => 'Otieno']);

        self::assertResponseRedirects('/profile/contact');
        self::assertSame('Otieno', $this->reload($account)->getVolunteer()->getLastName());
    }

    #[Test]
    public function saveAndFinishLaterGoesBackToTheOverview(): void
    {
        $client = static::createClient();
        $this->signIn($client);

        $this->submitStep($client, 'social', ['instagram' => '@amani'], action: 'finish');

        self::assertResponseRedirects('/profile');
    }

    #[Test]
    public function sensitiveFieldsAreDroppedWithoutConsent(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);

        $this->submitStep($client, 'contact', ['emergencyContacts' => 'Mama, +254 700 000 001']);

        $volunteer = $this->reload($account)->getVolunteer();
        self::assertNull($volunteer->getEmergencyContacts());
        self::assertNull($volunteer->getSensitiveDataConsentAt());
    }

    #[Test]
    public function withdrawingConsentDeletesWhatItCovered(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $this->submitStep($client, 'contact', ['sensitiveDataConsent' => '1', 'emergencyContacts' => 'Mama, +254 700 000 001']);
        $this->submitStep($client, 'about', ['sensitiveDataConsent' => '1', 'gender' => 'male']);
        self::assertNotNull($this->reload($account)->getVolunteer()->getEmergencyContacts());

        // Unticked on the About page: emergency contacts go too (s.32(2)).
        $this->submitStep($client, 'about', ['gender' => 'male']);

        $volunteer = $this->reload($account)->getVolunteer();
        self::assertNull($volunteer->getSensitiveDataConsentAt());
        self::assertNull($volunteer->getGender());
        self::assertNull($volunteer->getEmergencyContacts());
    }

    #[Test]
    public function internalFieldsCannotBeWritten(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);

        $this->submitStep($client, 'about', ['notes' => 'a note only UCESCO writes', 'supervisor' => 'me']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This form should not contain extra fields.');
        $volunteer = $this->reload($account)->getVolunteer();
        self::assertNull($volunteer->getNotes());
        self::assertNull($volunteer->getSupervisor());
    }

    #[Test]
    public function anUnknownPageIsA404(): void
    {
        $client = static::createClient();
        $this->signIn($client);

        $client->request('GET', '/profile/notes');

        self::assertResponseStatusCodeSame(404);
    }

    /** UCESCO asked, 2026-12-07, that these stay on the record but off the application. */
    #[Test]
    public function passportDetailsAndFavouriteFoodAreNotAskedNorWritable(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);

        $client->request('GET', '/profile/passport');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/profile/photo');
        self::assertSelectorNotExists('[name*="passport"]');

        $this->submitStep($client, 'photo', ['passportNumber' => 'AB123456', 'passportExpiresOn' => '2030-01-01']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This form should not contain extra fields.');

        $this->submitStep($client, 'background', ['favouriteFood' => 'ugali']);
        self::assertResponseStatusCodeSame(422);

        $volunteer = $this->reload($account)->getVolunteer();
        self::assertNull($volunteer->getPassportNumberCiphertext());
        self::assertNull($volunteer->getPassportExpiresOn());
        self::assertNull($volunteer->getFavouriteFood());
    }

    #[Test]
    public function aVolunteerDeclaresTheirFirstStayOnceAndThenOnlyReadsIt(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $branch = BranchFactory::find(['name' => 'Nairobi (HQ)']);

        $this->submitStep($client, 'stay', [
            'stay' => ['branch' => (string) $branch->getId(), 'startDate' => '2027-02-01', 'endDate' => '2027-03-15'],
            'pickupAirport' => 'NBO',
        ]);

        self::assertResponseRedirects('/profile/background');
        $stays = $this->reload($account)->getVolunteer()->getStays();
        self::assertCount(1, $stays);
        $stay = $stays->first();
        self::assertInstanceOf(Stay::class, $stay);
        self::assertTrue($stay->isSelfDeclared());
        self::assertNull($stay->getCreatedBy());
        self::assertEquals(new \DateTimeImmutable('2027-02-01'), $stay->getStartDate());

        // From now on the page shows it, and the form no longer offers it.
        $client->request('GET', '/profile/stay');
        self::assertSelectorTextContains('body', 'Waiting for the Volunteer Manager to confirm.');
        self::assertSelectorNotExists('select[name="portal_section_form[stay][branch]"]');

        $this->submitStep($client, 'stay', [
            'stay' => ['branch' => (string) $branch->getId(), 'startDate' => '2027-05-01', 'endDate' => '2027-06-01'],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->reload($account)->getVolunteer()->getStays());
    }

    #[Test]
    public function aHalfFilledStayIsRefusedWithItsReason(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $branch = BranchFactory::find(['name' => 'Nairobi (HQ)']);

        $this->submitStep($client, 'stay', ['stay' => ['branch' => (string) $branch->getId(), 'startDate' => '', 'endDate' => '']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Enter the first day of the stay.');
        self::assertCount(0, $this->reload($account)->getVolunteer()->getStays());
    }

    #[Test]
    public function aVolunteerChangesTheirPassword(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $oldHash = $account->getPassword();

        $crawler = $client->request('GET', '/password');
        $client->submit($crawler->selectButton('Change password')->form([
            'portal_password_form[currentPassword]' => VolunteerAccountFactory::PLAIN_PASSWORD,
            'portal_password_form[newPassword]' => 'another sentence that is long',
        ]));

        self::assertResponseRedirects('/profile');
        self::assertNotSame($oldHash, $this->reload($account)->getPassword());
        // Still signed in with the new hash.
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function aWrongCurrentPasswordChangesNothing(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        $oldHash = $account->getPassword();

        $crawler = $client->request('GET', '/password');
        $client->submit($crawler->selectButton('Change password')->form([
            'portal_password_form[currentPassword]' => 'not my password at all',
            'portal_password_form[newPassword]' => 'another sentence that is long',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This is not your current password.');
        self::assertSame($oldHash, $this->reload($account)->getPassword());
    }

    #[Test]
    public function aVolunteerSessionOpensNoStaffScreen(): void
    {
        $client = static::createClient();
        $this->signIn($client);

        $client->request('GET', '/admin/volunteers');
        self::assertResponseRedirects('/admin/login');

        $client->request('GET', '/api/volunteers');
        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function aStaffSessionOpensNoVolunteerProfile(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/profile');

        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function theOverviewListsWhatIsMissingAndTheStayState(): void
    {
        $client = static::createClient();
        $account = $this->signIn($client);
        StayFactory::createOne(['volunteer' => $account->getVolunteer()]);

        $client->request('GET', '/profile');

        self::assertSelectorTextContains('body', 'the Volunteer Manager would like: Nationality');
        self::assertSelectorTextContains('body', 'Confirmed by UCESCO');
        // Empty optional pages say so, rather than "Done".
        self::assertSelectorTextContains('li:contains("Social media")', 'Optional');
        self::assertSelectorTextContains('li:contains("Your stay")', 'Done');
    }

    private function signIn(KernelBrowser $client): VolunteerAccount
    {
        $account = VolunteerAccountFactory::createOne();
        $client->loginUser($account, 'portal');

        return $account;
    }

    /**
     * Posts one section page with its CSRF token. Fields not given are
     * submitted empty, as an untouched browser form would send them.
     *
     * @param array<string, mixed> $fields
     */
    private function submitStep(KernelBrowser $client, string $step, array $fields, string $action = 'continue'): void
    {
        $crawler = $client->request('GET', '/profile/' . $step);
        $token = $crawler->filter('input[name="portal_section_form[_token]"]')->attr('value');

        $client->request('POST', '/profile/' . $step, [
            'portal_section_form' => [...$fields, '_token' => $token],
            '_action' => $action,
        ]);
    }

    private function reload(VolunteerAccount $account): VolunteerAccount
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $fresh = $entityManager->find(VolunteerAccount::class, $account->getId());
        self::assertInstanceOf(VolunteerAccount::class, $fresh);
        self::assertInstanceOf(Volunteer::class, $fresh->getVolunteer());

        return $fresh;
    }
}
