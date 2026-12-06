<?php

declare(strict_types=1);

namespace App\Portal;

use App\Entity\Volunteer;
use App\Repository\VolunteerAccountRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;

/**
 * Deleting a volunteer deletes their portal login with them (ADR 0052).
 * SQLite runs without foreign keys here, so the column's ON DELETE CASCADE
 * does nothing, and Volunteer has no inverse side to cascade from (it would
 * be loaded eagerly on every list). preRemove fires on remove(), before the
 * flush, so the account joins the same flush, deleted first.
 */
#[AsEntityListener(event: Events::preRemove, entity: Volunteer::class)]
final readonly class VolunteerAccountRemover
{
    public function __construct(private VolunteerAccountRepository $accounts) {}

    public function preRemove(Volunteer $volunteer, PreRemoveEventArgs $args): void
    {
        $account = $this->accounts->findOneBy(['volunteer' => $volunteer]);
        if (null !== $account) {
            $args->getObjectManager()->remove($account);
        }
    }
}
