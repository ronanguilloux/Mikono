<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Symfony\Component\Serializer\Attribute\Groups;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use App\Enum\ActivityDuration;
use App\Repository\ActivityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ApiResource(
    operations: [
        new GetCollection(
            order: ['date' => 'DESC'],
            parameters: [
                'volunteer' => new QueryParameter(filter: new ExactFilter(), property: 'volunteer'),
                'program' => new QueryParameter(filter: new ExactFilter(), property: 'program'),
                'project' => new QueryParameter(filter: new ExactFilter(), property: 'program.project'),
                'activityType' => new QueryParameter(filter: new ExactFilter(), property: 'activityType'),
                'date' => new QueryParameter(filter: new DateFilter(), property: 'date', constraints: new Assert\All(new Assert\Date())),
            ],
        ),
        new Get(),
    ],
    normalizationContext: ['groups' => ['activity:read', 'api:ref']],
)]
#[ORM\Entity(repositoryClass: ActivityRepository::class)]
class Activity implements Authored
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['activity:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    #[Groups(['activity:read'])]
    private ?\DateTimeImmutable $date = null;

    #[ORM\ManyToOne(targetEntity: Volunteer::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['activity:read'])]
    private ?Volunteer $volunteer = null;

    /**
     * The volunteer's stay covering this activity's date — what gives the
     * activity its branch. ActivityController resolves it from volunteer and
     * date on every save, which is why it is never a form field and why
     * $volunteer can stay alongside it without drifting. See ADR 0026.
     */
    #[ORM\ManyToOne(targetEntity: Stay::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['activity:read'])]
    private ?Stay $stay = null;

    /**
     * The activity's project is this program's — derived, never stored
     * alongside it (ADR 0030). ActivityController checks on every save that
     * the program offers the type and covers the date.
     */
    #[ORM\ManyToOne(targetEntity: Program::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choose a program.')]
    #[Groups(['activity:read'])]
    private ?Program $program = null;

    #[ORM\ManyToOne(targetEntity: ActivityType::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['activity:read'])]
    private ?ActivityType $activityType = null;

    #[ORM\Column(length: 20, enumType: ActivityDuration::class)]
    #[Assert\NotNull]
    #[Groups(['activity:read'])]
    private ?ActivityDuration $duration = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['activity:read'])]
    private ?string $durationOther = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['activity:read'])]
    private ?string $notes = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['activity:read'])]
    private ?User $loggedBy = null;

    // No createdBy: loggedBy already says who added it. See ADR 0043.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['activity:read'])]
    private ?User $updatedBy = null;

    /**
     * The VM's own roster messages sometimes end "Accompanied by Edna and
     * Sam" — two staff on one group — so this is a collection, not a single
     * escort. See ADR 0013.
     *
     * @var Collection<int, Escort>
     */
    #[ORM\ManyToMany(targetEntity: Escort::class)]
    #[ORM\JoinTable(name: 'activity_escort')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    #[Groups(['activity:read'])]
    private Collection $escorts;

    #[ORM\Column]
    #[Groups(['activity:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    #[Groups(['activity:read'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->escorts = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getVolunteer(): ?Volunteer
    {
        return $this->volunteer;
    }

    public function setVolunteer(?Volunteer $volunteer): static
    {
        $this->volunteer = $volunteer;

        return $this;
    }

    public function getStay(): ?Stay
    {
        return $this->stay;
    }

    public function setStay(?Stay $stay): static
    {
        $this->stay = $stay;

        return $this;
    }

    public function getProgram(): ?Program
    {
        return $this->program;
    }

    public function setProgram(?Program $program): static
    {
        $this->program = $program;

        return $this;
    }

    #[Groups(['activity:read'])]
    public function getProject(): ?Project
    {
        return $this->program?->getProject();
    }

    public function getActivityType(): ?ActivityType
    {
        return $this->activityType;
    }

    public function setActivityType(?ActivityType $activityType): static
    {
        $this->activityType = $activityType;

        return $this;
    }

    public function getDuration(): ?ActivityDuration
    {
        return $this->duration;
    }

    public function setDuration(?ActivityDuration $duration): static
    {
        $this->duration = $duration;

        return $this;
    }

    public function getDurationOther(): ?string
    {
        return $this->durationOther;
    }

    public function setDurationOther(?string $durationOther): static
    {
        $this->durationOther = $durationOther;

        return $this;
    }

    #[Assert\Callback]
    public function validateDurationOther(ExecutionContextInterface $context): void
    {
        ActivityDuration::checkOtherIsSpecified($this->duration, $this->durationOther, $context);
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getLoggedBy(): ?User
    {
        return $this->loggedBy;
    }

    public function setLoggedBy(?User $loggedBy): static
    {
        $this->loggedBy = $loggedBy;

        return $this;
    }

    /** @return Collection<int, Escort> */
    public function getEscorts(): Collection
    {
        return $this->escorts;
    }

    public function addEscort(Escort $escort): static
    {
        if (!$this->escorts->contains($escort)) {
            $this->escorts->add($escort);
        }

        return $this;
    }

    public function removeEscort(Escort $escort): static
    {
        $this->escorts->removeElement($escort);

        return $this;
    }

    /** @return list<string> */
    public function getEscortNames(): array
    {
        return array_values(array_map(
            static fn(Escort $escort) => $escort->getName(),
            $this->escorts->toArray(),
        ));
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function recordAuthor(?User $user, bool $isNew): void
    {
        $this->updatedBy = $user;
    }
}
