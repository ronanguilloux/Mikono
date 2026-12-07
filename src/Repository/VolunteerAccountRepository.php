<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Volunteer;
use App\Entity\VolunteerAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<VolunteerAccount>
 */
class VolunteerAccountRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VolunteerAccount::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof VolunteerAccount) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /**
     * Whether /join must refuse this email: it already logs someone in, or it
     * is on any volunteer record (an imported legacy one included). Linking to
     * that record would need proof the visitor owns the address, which only
     * the reset email will give (ADR 0052). Case-insensitive on both sides.
     */
    public function isEmailKnown(string $email): bool
    {
        $email = VolunteerAccount::normalizeEmail($email);
        if ('' === $email) {
            return false;
        }

        if (null !== $this->findOneBy(['email' => $email])) {
            return true;
        }

        return (int) $this->getEntityManager()
            ->createQuery('SELECT COUNT(v.id) FROM ' . Volunteer::class . ' v WHERE LOWER(TRIM(v.email)) = :email')
            ->setParameter('email', $email)
            ->getSingleScalarResult() > 0;
    }

    /**
     * Which of these volunteers signed up on the portal, in one query for a
     * whole list page.
     *
     * @param list<Volunteer> $volunteers
     *
     * @return array<int, true> volunteer id => true
     */
    public function findVolunteerIdsWithAccount(array $volunteers): array
    {
        if ([] === $volunteers) {
            return [];
        }

        /** @var list<array{volunteerId: int|string}> $rows */
        $rows = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.volunteer) AS volunteerId')
            ->where('a.volunteer IN (:volunteers)')
            ->setParameter('volunteers', $volunteers)
            ->getQuery()
            ->getArrayResult();

        return array_fill_keys(array_map(static fn(array $row): int => (int) $row['volunteerId'], $rows), true);
    }

    /**
     * Accounts created since that day, newest first, with the stays and
     * skills the profile checklist reads.
     *
     * @return list<VolunteerAccount>
     */
    public function findCreatedSince(\DateTimeImmutable $since): array
    {
        /** @var list<VolunteerAccount> $accounts */
        $accounts = $this->createQueryBuilder('a')
            ->addSelect('v', 'stay', 'skill')
            ->join('a.volunteer', 'v')
            ->leftJoin('v.stays', 'stay')
            ->leftJoin('v.skills', 'skill')
            ->where('a.createdAt >= :since')
            ->setParameter('since', $since)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $accounts;
    }

    /** Accounts no staff member has opened yet: the nav's "new sign-ups". */
    public function countUnreviewed(): int
    {
        return $this->count(['reviewedAt' => null]);
    }
}
