<?php

declare(strict_types=1);

namespace App\Report;

use App\Enum\VolunteerStatus;
use App\Repository\VolunteerAccountRepository;

/**
 * Portal sign-ups still missing something, for the home screen. An
 * application is listed while all of these hold:
 *
 * - it came through the portal (a VolunteerAccount): staff-entered and
 *   imported records are not applications;
 * - it was made in the last RECENT_DAYS days, so an abandoned sign-up
 *   drops off instead of staying forever;
 * - the volunteer hasn't arrived: no stay, or only a future one. Once a
 *   stay has started, the gaps are the Volunteer Manager's to fill in person;
 * - their own /profile checklist is incomplete
 *   (Volunteer::missingChecklistItems(), the same rule the volunteer sees).
 *
 * Newest sign-up first.
 */
final readonly class IncompleteApplicationFinder
{
    public const int RECENT_DAYS = 30;

    private const array LABELS = [
        'nationality' => 'nationality',
        'countryOfResidence' => 'country of residence',
        'dateOfBirth' => 'date of birth',
        'emergencyContacts' => 'emergency contacts',
        'profession' => 'profession',
        'interests' => 'interests',
        'skills' => 'skills',
        'stay' => 'stay dates',
    ];

    public function __construct(private VolunteerAccountRepository $accounts) {}

    /** @return list<IncompleteApplication> */
    public function find(\DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        $applications = [];

        foreach ($this->accounts->findCreatedSince($today->modify('-' . self::RECENT_DAYS . ' days')) as $account) {
            $volunteer = $account->getVolunteer();
            $id = $volunteer->getId();
            $missing = $volunteer->missingChecklistItems();
            if (null === $id || [] === $missing || !\in_array($volunteer->getStatus($today), [VolunteerStatus::NoStay, VolunteerStatus::Upcoming], true)) {
                continue;
            }

            $starts = [];
            foreach ($volunteer->getStays() as $stay) {
                $start = $stay->getStartDate();
                if (null !== $start && $start > $today) {
                    $starts[] = $start;
                }
            }

            $applications[] = new IncompleteApplication(
                $id,
                $volunteer->getFullName(),
                $account->getCreatedAt(),
                $account->getProfileUpdatedAt(),
                array_map(static fn(string $item): string => self::LABELS[$item] ?? $item, $missing),
                [] === $starts ? null : min($starts),
            );
        }

        return $applications;
    }
}
