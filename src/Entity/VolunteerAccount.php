<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VolunteerAccountRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A volunteer's own login to the portal (/join, /login, /profile). Kept apart from both
 * Volunteer and the staff User on purpose (ADR 0052):
 *
 * - the login must be unique, while Volunteer::$email is an optional contact
 *   field that legacy rows may share;
 * - a staff edit of that contact email must never change anyone's login;
 * - the password hash stays off the entity /api, /mcp and every export serve;
 * - only ROLE_VOLUNTEER, never ROLE_USER, so no staff screen ever opens.
 *
 * Deliberately not an ApiResource and without serializer groups.
 */
#[ORM\Entity(repositoryClass: VolunteerAccountRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_volunteer_account_email', fields: ['email'])]
class VolunteerAccount implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string ROLE = 'ROLE_VOLUNTEER';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column]
    private string $password = '';

    // Owning side only, no inverse on Volunteer: Doctrine can't load an inverse
    // one-to-one lazily, so every volunteer on every list would cost a query.
    // VolunteerAccountRepository looks accounts up instead.
    #[ORM\OneToOne(targetEntity: Volunteer::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Volunteer $volunteer;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // The last time the volunteer saved their own profile; how the staff page
    // tells "edited by the volunteer" from a staff edit (updatedBy is null).
    #[ORM\Column]
    private \DateTimeImmutable $profileUpdatedAt;

    // Null until a staff member first opens the volunteer: the "new sign-ups"
    // count in the nav.
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    public function __construct(Volunteer $volunteer, string $email)
    {
        $this->volunteer = $volunteer;
        $this->email = self::normalizeEmail($email);
        $this->createdAt = new \DateTimeImmutable();
        $this->profileUpdatedAt = $this->createdAt;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        return '' === $this->email ? throw new \LogicException('A volunteer account has an email.') : $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return [self::ROLE];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getVolunteer(): Volunteer
    {
        return $this->volunteer;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getProfileUpdatedAt(): \DateTimeImmutable
    {
        return $this->profileUpdatedAt;
    }

    public function markProfileUpdated(): void
    {
        $this->profileUpdatedAt = new \DateTimeImmutable();
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function markReviewed(): void
    {
        $this->reviewedAt ??= new \DateTimeImmutable();
    }

    /**
     * The session keeps only what the firewall needs to reload the account;
     * the volunteer graph (stays, photo, skills) never goes into it.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'password' => hash('crc32c', $this->password)];
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->id = \is_int($data['id'] ?? null) ? $data['id'] : null;
        $this->email = \is_string($data['email'] ?? null) ? $data['email'] : '';
        $this->password = \is_string($data['password'] ?? null) ? $data['password'] : '';
    }
}
