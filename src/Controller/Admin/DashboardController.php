<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Report\AnniversaryReminderFinder;
use App\Report\ArrivalReminderFinder;
use App\Report\BirthdayReminderFinder;
use App\Report\DepartureReminderFinder;
use App\Report\IncompleteApplicationFinder;
use App\Report\OccupancyLookAhead;
use App\Report\QuietProjectFinder;
use App\Report\RosterBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    /** Each project block on the home screen; the rest is on /reports/projects. */
    private const int HOME_LIST_SIZE = 10;

    public function __construct(
        private readonly RosterBuilder $rosters,
        private readonly QuietProjectFinder $quietProjects,
        private readonly BirthdayReminderFinder $birthdays,
        private readonly ArrivalReminderFinder $arrivals,
        private readonly AnniversaryReminderFinder $anniversaries,
        private readonly OccupancyLookAhead $occupancy,
        private readonly DepartureReminderFinder $departures,
        private readonly IncompleteApplicationFinder $applications,
    ) {}

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        $today = new \DateTimeImmutable('today');

        return $this->render('dashboard/index.html.twig', [
            'greeting' => $this->greetingFor(new \DateTimeImmutable()),
            'today' => $today,
            'todayRoster' => $this->rosters->buildFor($today),
            'tomorrowRoster' => $this->rosters->buildFor($today->modify('+1 day')),
            'incompleteApplications' => \array_slice($this->applications->find($today), 0, self::HOME_LIST_SIZE),
            'applications_recent_days' => IncompleteApplicationFinder::RECENT_DAYS,
            'recentProjects' => \array_slice($this->quietProjects->findRecentlyVisited($today), 0, self::HOME_LIST_SIZE),
            'quietProjects' => \array_slice($this->quietProjects->find($today), 0, self::HOME_LIST_SIZE),
            'quiet_after_days' => QuietProjectFinder::WARN_AFTER_DAYS,
            'birthdays' => $this->birthdays->find($today),
            'arrivals' => $this->arrivals->find($today),
            'departures' => $this->departures->find($today),
            'anniversaries' => $this->anniversaries->find($today),
            'occupancy' => $this->occupancy->calculate($today),
            'occupancy_weeks' => OccupancyLookAhead::WEEKS,
        ]);
    }

    private function greetingFor(\DateTimeImmutable $now): string
    {
        $hour = (int) $now->format('G');

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
    }
}
