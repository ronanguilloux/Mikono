<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class DataMapControllerTest extends WebTestCase
{
    #[Test]
    public function aRegularRoleUserIsForbiddenFromTheDataMap(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/admin/datamap');

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function anAdminCanReadTheDataMap(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/admin/datamap');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'What the application keeps');
        self::assertSelectorExists('a[href="/admin/datamap"]');
    }

    #[Test]
    public function aRegularRoleUserIsForbiddenFromTheArchitecturePage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_USER']]));

        $client->request('GET', '/admin/datamap/architecture');

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function anAdminCanReadTheArchitecturePage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/admin/datamap/architecture');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'How the application is built');
        self::assertSelectorExists('a[href="/admin/datamap/architecture"]');
    }
}
