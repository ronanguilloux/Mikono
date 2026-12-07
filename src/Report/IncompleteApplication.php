<?php

declare(strict_types=1);

namespace App\Report;

final readonly class IncompleteApplication
{
    public function __construct(
        public int $volunteerId,
        public string $fullName,
        public \DateTimeImmutable $signedUpAt,
        public \DateTimeImmutable $profileUpdatedAt,
        /** @var list<string> staff-facing labels, in checklist order */
        public array $missing,
        /** Their next stay's start, null while they have declared none. */
        public ?\DateTimeImmutable $arrivesOn,
    ) {}
}
