<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\VolunteerAccount;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * A volunteer's portal login (ADR 0052). Tests only: the dev dataset comes
 * from the roster archive (ADR 0012), and nobody there signed up online.
 *
 * The password is hashed by the factory, so a test can log in through
 * /my/login with PLAIN_PASSWORD.
 *
 * @extends PersistentObjectFactory<VolunteerAccount>
 */
final class VolunteerAccountFactory extends PersistentObjectFactory
{
    public const string PLAIN_PASSWORD = 'mangoes taste better in Kibera';

    public static function class(): string
    {
        return VolunteerAccount::class;
    }

    protected function defaults(): array
    {
        return [
            'volunteer' => VolunteerFactory::new()->withoutStay(),
            'email' => self::faker()->unique()->safeEmail(),
        ];
    }

    protected function initialize(): static
    {
        // The constructor takes `volunteer` and `email` by name, which is how
        // Foundry instantiates by default. The native hasher's password_verify()
        // accepts any algorithm's hash, so a cheap bcrypt one is enough here.
        return $this->afterInstantiate(static function (VolunteerAccount $account): void {
            $account->setPassword(password_hash(self::PLAIN_PASSWORD, \PASSWORD_BCRYPT, ['cost' => 4]));
        });
    }
}
