<?php

declare(strict_types=1);

namespace App\Tests\Functional\Portal;

use App\Factory\UserFactory;
use App\Factory\VolunteerAccountFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The root is the volunteers', the Volunteer Manager works under /admin
 * (ADR 0053), and each side's session means nothing on the other.
 */
#[ResetDatabase]
final class FrontDoorTest extends WebTestCase
{
    #[Test]
    public function aVisitorAtTheRootIsSentToTheSignUp(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/join');
    }

    #[Test]
    public function aSignedInVolunteerAtTheRootIsSentToTheirProfile(): void
    {
        $client = static::createClient();
        $client->loginUser(VolunteerAccountFactory::createOne(), 'portal');

        $client->request('GET', '/');

        self::assertResponseRedirects('/profile');
    }

    #[Test]
    public function theRootIsTheVolunteersEvenForStaff(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/');
        self::assertResponseRedirects('/join');

        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function aVolunteerSessionIsAskedForAStaffLoginUnderAdmin(): void
    {
        $client = static::createClient();
        $client->loginUser(VolunteerAccountFactory::createOne(), 'portal');

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/login');
    }

    #[Test]
    public function theTwoLoginPagesAreDistinct(): void
    {
        $client = static::createClient();

        $client->request('GET', '/login');
        self::assertSelectorTextContains('h1', 'Log in to your volunteer profile');

        $client->request('GET', '/admin/login');
        self::assertSelectorTextContains('h1', 'UCESCO Volunteer Manager');
    }

    /** No redirects from the old staff addresses: they are simply gone (ADR 0053). */
    #[Test]
    public function anOldStaffAddressIsA404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/volunteers');

        self::assertResponseStatusCodeSame(404);
    }
}
