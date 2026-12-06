<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ActivityDuration;
use App\Factory\ActivityFactory;
use App\Factory\ActivityTypeFactory;
use App\Factory\BeneficiaryGroupFactory;
use App\Factory\BranchFactory;
use App\Factory\EscortFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\SourceFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class ReportControllerTest extends WebTestCase
{
    #[Test]
    public function aggregatesTotalDaysCorrectlyAcrossMultipleActivities(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ronan', 'lastName' => 'Guilloux']);
        $project = ProjectFactory::createOne(['name' => 'Bright Achievers']);
        $activityType = ActivityTypeFactory::createOne();

        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => $project,
            'activityType' => $activityType,
            'duration' => ActivityDuration::FullDay,
            'date' => new \DateTimeImmutable('2026-08-11'),
        ]);
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => $project,
            'activityType' => $activityType,
            'duration' => ActivityDuration::HalfDay,
            'date' => new \DateTimeImmutable('2026-08-18'),
        ]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ronan Guilloux');
        self::assertSelectorTextContains('body', '1.5');
        self::assertSelectorTextContains('body', '18 Aug 2026');
    }

    /**
     * Escorts are counted in days on duty and site visits, never in summed
     * volunteer durations, and an empty escort list is "not recorded", not a
     * claim that nobody went.
     */
    #[Test]
    public function theEscortTabCountsDaysOnDutyNotVolunteerDays(): void
    {
        $client = static::createClient();
        $hassan = EscortFactory::createOne(['name' => 'Hassan']);
        $date = new \DateTimeImmutable('2026-08-11');
        ActivityFactory::createMany(2, ['date' => $date, 'duration' => ActivityDuration::FullDay, 'escorts' => [$hassan]]);
        ActivityFactory::createOne(['date' => $date, 'escorts' => []]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=escort');

        self::assertResponseIsSuccessful();
        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame(
            ['Escort', 'Days on duty', 'Site visits', 'Activities', 'Most recent'],
            $screen->filter('thead th')->each(static fn($th) => trim($th->text())),
        );
        // Two activities at two projects on one date: 1 day, 2 site visits.
        $first = $screen->filter('tbody tr')->eq(0)->filter('td')->each(static fn($td) => trim($td->text()));
        self::assertSame(['Hassan', '1', '2', '2', '11 Aug 2026'], $first);
        $second = $screen->filter('tbody tr')->eq(1);
        self::assertStringContainsString('No escort recorded', $second->text());
        self::assertCount(0, $second->filter('td:first-child a'));
        self::assertSame('By escort', trim($crawler->filter('nav[aria-label="Report breakdown"] a[aria-current="page"]')->text()));

        self::assertCount(10, $crawler->filter('[data-report-panel="print"] table')); // nine breakdowns and the period chart's hidden table
    }

    #[Test]
    public function anArrayTabFallsBackToTheVolunteerBreakdown(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab[]=escort');

        self::assertResponseIsSuccessful();
        self::assertSame('By volunteer', trim($crawler->filter('nav[aria-label="Report breakdown"] a[aria-current="page"]')->text()));
    }

    #[Test]
    public function showsAPlaceholderMessageWhenNoActivitiesExist(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No activities logged yet.');
    }

    #[Test]
    public function theKpiTilesReportHeadlineFigures(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        VolunteerFactory::new()->inactive()->create();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => $project,
            'activityType' => $activityType,
            'duration' => ActivityDuration::FullDay,
            'date' => new \DateTimeImmutable('yesterday'),
        ]);
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => $project,
            'activityType' => $activityType,
            'duration' => ActivityDuration::HalfDay,
            'date' => new \DateTimeImmutable('tomorrow'),
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        $tiles = $crawler->filter('[data-kpi-tiles] > div');
        self::assertCount(4, $tiles);
        self::assertStringContainsString('2', $tiles->eq(0)->text());
        self::assertStringContainsString('1 present · 0 upcoming · 1 engaged', $tiles->eq(0)->text());
        self::assertStringContainsString('incl. 1 planned', $tiles->eq(2)->text());
        self::assertStringContainsString('1.5', $tiles->eq(3)->text());
    }

    #[Test]
    public function theTotalDaysTileFlagsActivitiesItCannotCount(): void
    {
        // ActivityDuration::Other carries an unparsed free-text duration, so
        // the total is knowingly short — the tile has to say so.
        $client = static::createClient();
        ActivityFactory::createOne([
            'duration' => ActivityDuration::Other,
            'durationOther' => 'two hours after school',
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertStringContainsString('1 not counted', $crawler->filter('[data-kpi-tiles] > div')->eq(3)->text());
    }

    #[Test]
    public function theTopVolunteersCardRanksAtMostFiveByTotalDays(): void
    {
        $client = static::createClient();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();

        // Six volunteers, descending days: the sixth must not appear.
        foreach (['Aiyana', 'Beatrice', 'Charles', 'Daniel', 'Esther', 'Faith'] as $index => $firstName) {
            $volunteer = VolunteerFactory::createOne(['firstName' => $firstName, 'lastName' => 'Otieno']);
            ActivityFactory::createMany(6 - $index, [
                'volunteer' => $volunteer,
                'project' => $project,
                'activityType' => $activityType,
                'duration' => ActivityDuration::FullDay,
            ]);
        }

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $ranked = $crawler->filter('[aria-labelledby="top-volunteers-heading"] li');
        self::assertCount(5, $ranked);
        self::assertStringContainsString('Aiyana Otieno', $ranked->eq(0)->text());
        self::assertStringContainsString('6.0 days', $ranked->eq(0)->text());
        self::assertStringContainsString('Esther Otieno', $ranked->eq(4)->text());
        self::assertStringNotContainsString('Faith Otieno', $crawler->filter('[aria-labelledby="top-volunteers-heading"]')->text());
    }

    #[Test]
    public function theTopVolunteersCardLinksEachNameToThatVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ronan', 'lastName' => 'Guilloux']);
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => ProjectFactory::createOne(),
            'activityType' => ActivityTypeFactory::createOne(),
            'duration' => ActivityDuration::FullDay,
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $link = $crawler->filter('[aria-labelledby="top-volunteers-heading"] li a');
        self::assertCount(1, $link);
        self::assertSame('Ronan Guilloux', trim($link->text()));
        // A recognition card names a person, so the click lands on that person
        // — not on the filtered activity list, which volunteer/show.html.twig
        // then offers as "See in Activities →".
        self::assertSame(
            sprintf('/admin/volunteers/%d', $volunteer->getId()),
            $link->attr('href'),
        );
    }

    #[Test]
    public function theVolunteerBreakdownLinksEachNameToThatVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ronan', 'lastName' => 'Guilloux']);
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'project' => ProjectFactory::createOne(['name' => 'Bright Achievers']),
            'activityType' => ActivityTypeFactory::createOne(),
            'duration' => ActivityDuration::FullDay,
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $link = $crawler->filter('[data-report-panel="screen"] table tbody td:first-child a');
        self::assertCount(1, $link);
        self::assertSame('Ronan Guilloux', trim($link->text()));
        // Same destination as the Top volunteers card above it: one name, one
        // place to land.
        self::assertSame(
            sprintf('/admin/volunteers/%d', $volunteer->getId()),
            $link->attr('href'),
        );

        // The link is followable, and lands on that volunteer's own page.
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ronan Guilloux');
    }

    #[Test]
    public function theProjectBreakdownLinksEachNameToItsPage(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=project');

        $link = $crawler->filter('[data-report-panel="screen"] table tbody td:first-child a');
        self::assertCount(1, $link);
        self::assertSame('Bright Achievers', trim($link->text()));
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bright Achievers');
        self::assertSelectorExists('[data-project-programs]');
    }

    #[Test]
    public function twoVolunteersSharingAFullNameStaySeparateRows(): void
    {
        $client = static::createClient();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();

        // Same first and last name, two different people — the summary buckets
        // by id, so this is two rows of 1.0 day, not one row of 2.0.
        for ($i = 0; $i < 2; ++$i) {
            ActivityFactory::createOne([
                'volunteer' => VolunteerFactory::createOne(['firstName' => 'Hellen', 'lastName' => 'Muthoni']),
                'project' => $project,
                'activityType' => $activityType,
                'duration' => ActivityDuration::FullDay,
            ]);
        }

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $rows = $crawler->filter('[data-report-panel="screen"] table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('1.0', $rows->eq(0)->text());
        self::assertStringContainsString('1.0', $rows->eq(1)->text());
        // …and each row links to its own volunteer, not to a shared one.
        $hrefs = $crawler->filter('[data-report-panel="screen"] table tbody td:first-child a')
            ->each(static fn(Crawler $a) => $a->attr('href'));
        self::assertCount(2, array_unique($hrefs));
    }

    #[Test]
    public function thePrintButtonIsOfferedAndHiddenOnPaper(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $button = $crawler->filter('button[onclick="window.print()"]');
        self::assertCount(1, $button);
        self::assertStringContainsString('print:hidden', (string) $button->attr('class'));
        self::assertStringContainsString('print:hidden', (string) $crawler->filter('header')->attr('class'));
    }

    #[Test]
    public function theBreakdownsAreTabbedAndDefaultToVolunteers(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['By branch', 'By project', 'By program', 'By activity type', 'By beneficiary group', 'By volunteer', 'By source', 'By escort', 'By period'],
            $crawler->filter('[data-report-panel="screen"] nav a')->each(static fn($a) => trim($a->text())),
        );
        self::assertSame(
            ['By branch', 'By project', 'By program', 'By activity type', 'By beneficiary group', 'By volunteer', 'By source', 'By escort', 'By period'],
            $crawler->filter('[data-report-panel="print"] h2')->each(static fn($h) => trim($h->text())),
        );
        // Switching breakdowns keeps the reader's scroll position (ADR 0040).
        self::assertSame(
            array_fill(0, 9, 'replace'),
            $crawler->filter('[data-report-panel="screen"] nav a')->each(static fn($a) => $a->attr('data-turbo-action')),
        );
        $active = $crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]');
        self::assertCount(1, $active);
        self::assertSame('By volunteer', trim($active->text()));
        self::assertStringContainsString('Ronan Guilloux', $this->screenPanel($crawler));
        self::assertStringNotContainsString('Bright Achievers', $this->screenPanel($crawler));
    }

    #[Test]
    public function theProjectTabShowsTheProjectBreakdown(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=project');

        self::assertResponseIsSuccessful();
        self::assertSame('By project', trim($crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]')->text()));
        self::assertStringContainsString('Bright Achievers', $this->screenPanel($crawler));
        self::assertStringNotContainsString('Ronan Guilloux', $this->screenPanel($crawler));
    }

    #[Test]
    public function theProjectTabShowsEachProjectsBranch(): void
    {
        $client = static::createClient();
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::new()->withoutStay(), 'project' => ProjectFactory::createOne(['name' => 'Likoni school', 'branch' => $mombasa])]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=project');

        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame(['Project', 'Branch'], $screen->filter('thead th')->slice(0, 2)->each(static fn($th) => trim($th->text())));
        self::assertSame(['Likoni school', 'Mombasa'], $screen->filter('tbody tr td')->slice(0, 2)->each(static fn($td) => trim($td->text())));
    }

    /**
     * Distinct people and days per activity type, planned included like the
     * other tabs. Its names aren't links: /activities has no type filter.
     */
    #[Test]
    public function theActivityTypeTabTotalsEachType(): void
    {
        $client = static::createClient();
        $tuition = ActivityTypeFactory::createOne(['name' => 'Computer tuition']);
        $volunteer = VolunteerFactory::createOne();
        ActivityFactory::createMany(2, ['volunteer' => $volunteer, 'activityType' => $tuition, 'duration' => ActivityDuration::FullDay]);
        ActivityFactory::createOne(['activityType' => $tuition, 'duration' => ActivityDuration::HalfDay, 'date' => new \DateTimeImmutable('tomorrow')]);
        ActivityFactory::createOne(['activityType' => ActivityTypeFactory::createOne(['name' => 'Medical camp']), 'duration' => ActivityDuration::HalfDay]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=type');

        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame('By activity type', trim($screen->filter('nav a[aria-current="page"]')->text()));
        self::assertSame(
            ['Activity type', 'Activities', 'Total days', 'Volunteers engaged', 'Most recent'],
            $screen->filter('thead th')->each(static fn($th) => trim($th->text())),
        );
        self::assertSame(['Computer tuition', '3', '2.5', '2'], $screen->filter('tbody tr')->eq(0)->filter('td')->slice(0, 4)->each(static fn($td) => trim($td->text())));
        self::assertSame(['Medical camp', '1', '0.5', '1'], $screen->filter('tbody tr')->eq(1)->filter('td')->slice(0, 4)->each(static fn($td) => trim($td->text())));
        self::assertCount(0, $screen->filter('tbody td:first-child a'));
    }

    /**
     * One year at a time (ADR 0041); each name leads to the volunteers who
     * came through it.
     */
    #[Test]
    public function theSourceTabCountsTheChosenYear(): void
    {
        $client = static::createClient();
        $tikTok = SourceFactory::find(['name' => 'TikTok']);
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['sources' => [$tikTok]]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('2025-03-10'), 'duration' => ActivityDuration::FullDay]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('2025-03-11'), 'duration' => ActivityDuration::FullDay]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=source&year=2025');

        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame('By source', trim($screen->filter('nav a[aria-current="page"]')->text()));
        self::assertSame('2025', trim($screen->filter('#report-year option[selected]')->text()));
        self::assertStringContainsString("Counts 2025's activities.", $screen->filter('[data-source-note]')->text());
        self::assertSame('replace', $screen->filter('form:has(#report-year)')->attr('data-turbo-action'));
        $first = $screen->filter('tbody tr')->eq(0);
        self::assertSame(['TikTok', '2', '2.0', '1'], $first->filter('td')->slice(0, 4)->each(static fn($td) => trim($td->text())));
        self::assertSame("/admin/volunteers?source={$tikTok->getId()}", $first->filter('a')->first()->attr('href'));
        self::assertStringContainsString('TikTok', $crawler->filter('[data-report-panel="print"]')->text());
    }

    /**
     * Newest first, so a month to come leads, tagged Planned. A change with
     * no earlier month to compare against is a dash, not a jump from zero.
     */
    #[Test]
    public function theMonthTabCountsEachMonthAndTagsMonthsToCome(): void
    {
        $client = static::createClient();
        $thisMonth = new \DateTimeImmutable('first day of this month midnight');
        $nextMonth = $thisMonth->modify('+1 month');
        StayFactory::createOne(['startDate' => $thisMonth, 'endDate' => $nextMonth->modify('+4 days')]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=month');

        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame('By period', trim($screen->filter('nav a[aria-current="page"]')->text()));
        $rows = $screen->filter('table')->last()->filter('tbody tr');
        $cells = static fn(int $row): array => $rows->eq($row)->filter('td')->slice(1)->each(static fn($td) => trim($td->text()));
        self::assertStringStartsWith($nextMonth->format('M Y'), trim($rows->eq(0)->filter('td')->first()->text()));
        self::assertSame('Planned', trim($rows->eq(0)->filter('td')->first()->filter('span')->text()));
        self::assertSame(['1', '0', '—', '0', '-1', '—', '0', '0', '—'], $cells(0));
        self::assertSame($thisMonth->format('M Y'), trim($rows->eq(1)->filter('td')->first()->text()));
        self::assertSame(['1', '—', '—', '1', '—', '—', '0', '—', '—'], $cells(1));
        self::assertCount(2, $crawler->filter('[data-report-panel="print"] table')->last()->filter('tbody tr'));
    }

    #[Test]
    public function theMonthTabBranchFilterNarrowsAndDegradesToEveryBranch(): void
    {
        $client = static::createClient();
        $mombasa = BranchFactory::createOne(['name' => 'Test Mombasa']);
        $today = new \DateTimeImmutable('today');
        StayFactory::createOne(['startDate' => $today, 'endDate' => $today]);
        StayFactory::createOne(['startDate' => $today, 'endDate' => $today, 'branch' => $mombasa]);
        $client->loginUser(UserFactory::createOne());
        $presentThisMonth = static fn(Crawler $crawler): string => trim($crawler->filter('[data-report-panel="screen"] table')->last()->filter('tbody tr')->first()->filter('td')->eq(1)->text());

        $crawler = $client->request('GET', "/admin/reports/volunteers?tab=month&branch={$mombasa->getId()}");
        self::assertSame('1', $presentThisMonth($crawler));
        self::assertSame('Test Mombasa', trim($crawler->filter('#report-branch option[selected]')->text()));
        self::assertSame('replace', $crawler->filter('form:has(#report-branch)')->attr('data-turbo-action'));

        // Malformed or unknown input degrades to every branch (ADR 0023).
        foreach (['/admin/reports/volunteers?tab=month&branch[]=1', '/admin/reports/volunteers?tab=month&branch=abc', '/admin/reports/volunteers?tab=month&branch=999999'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame('2', $presentThisMonth($crawler), $url);
            self::assertCount(0, $crawler->filter('#report-branch option[selected]'), $url);
        }
    }

    /**
     * By year, one change column per total: the year before is also the
     * same period last year. Anything but `step=year` is by month.
     */
    #[Test]
    public function thePeriodTabCountsByYearWhenAsked(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        StayFactory::createOne(['startDate' => $today, 'endDate' => $today]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=month&step=year');
        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame('By year', trim($screen->filter('#report-step option[selected]')->text()));
        self::assertSame(
            ['Year', 'Volunteers present', '± prev. year', 'New arrivals', '± prev. year', 'Volunteers engaged', '± prev. year'],
            $screen->filter('thead th')->each(static fn($th) => trim($th->text())),
        );
        self::assertSame([$today->format('Y'), '1', '—', '1', '—', '0', '—'], $screen->filter('table')->last()->filter('tbody tr')->first()->filter('td')->each(static fn($td) => trim($td->text())));

        foreach (['/admin/reports/volunteers?tab=month&step[]=year', '/admin/reports/volunteers?tab=month&step=week'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame('Month', trim($crawler->filter('[data-report-panel="screen"] thead th')->first()->text()), $url);
        }
    }

    /**
     * The chart draws "present" over the whole history, oldest first, and
     * stops at this month: later months are bookings, tagged in the table.
     */
    #[Test]
    public function thePeriodTabChartsPresentUpToThisMonth(): void
    {
        $client = static::createClient();
        $thisMonth = new \DateTimeImmutable('first day of this month midnight');
        $lastMonth = $thisMonth->modify('-1 month');
        StayFactory::createOne(['startDate' => $lastMonth, 'endDate' => $thisMonth->modify('+1 month +4 days')]);
        StayFactory::createOne(['startDate' => $lastMonth, 'endDate' => $lastMonth->modify('+4 days')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=month');
        $chart = $crawler->filter('[data-period-chart] figure');
        self::assertStringContainsString('Volunteers present per month, every branch', $chart->filter('figcaption')->text());
        self::assertStringContainsString('Peak 2 in ' . $lastMonth->format('M Y') . ' · this month 1', $chart->filter('figcaption')->text());
        self::assertSame(
            [[$lastMonth->format('M Y'), '2'], [$thisMonth->format('M Y'), '1']],
            $chart->filter('tbody tr')->each(static fn($tr) => [trim($tr->filter('th')->text()), trim($tr->filter('td')->text())]),
        );
    }

    #[Test]
    public function aMalformedOrUnknownYearFallsBackToThisYear(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        foreach (['/admin/reports/volunteers?tab=source&year[]=2025', '/admin/reports/volunteers?tab=source&year=abc', '/admin/reports/volunteers?tab=source&year=1990'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame(new \DateTimeImmutable('today')->format('Y'), trim($crawler->filter('#report-year option[selected]')->text()), $url);
        }
    }

    #[Test]
    public function theBeneficiaryGroupTabTotalsEachGroupTheProgramServes(): void
    {
        $client = static::createClient();
        $program = ProgramFactory::createOne(['beneficiaryGroups' => [BeneficiaryGroupFactory::createOne(['name' => 'Adolescent girls'])]]);
        ActivityFactory::createMany(2, ['program' => $program, 'duration' => ActivityDuration::FullDay]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=group');

        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame('By beneficiary group', trim($screen->filter('nav a[aria-current="page"]')->text()));
        self::assertSame(['Adolescent girls', '2', '2.0'], $screen->filter('tbody tr')->eq(0)->filter('td')->slice(0, 3)->each(static fn($td) => trim($td->text())));
    }

    /**
     * Program names repeat across projects, so each row carries its project,
     * and the name leads to that program's activities.
     */
    #[Test]
    public function theProgramTabTotalsEachProgramAndLinksToItsActivities(): void
    {
        $client = static::createClient();
        $peggyLucas = ProjectFactory::createOne(['name' => 'Peggy Lucas school']);
        $schoolSupport = ProgramFactory::createOne(['name' => 'School support', 'project' => $peggyLucas]);
        $tuition = ProgramFactory::createOne(['name' => 'Computer Tuition', 'project' => $peggyLucas]);
        ProgramFactory::createOne(['name' => 'School support', 'project' => ProjectFactory::createOne(['name' => 'Mt Hermon school'])]);
        ActivityFactory::createMany(2, ['program' => $schoolSupport, 'duration' => ActivityDuration::FullDay]);
        ActivityFactory::createOne(['program' => $tuition, 'duration' => ActivityDuration::HalfDay]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=program');

        self::assertSame('By program', trim($crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]')->text()));
        $rows = $crawler->filter('[data-report-panel="screen"] table tbody tr');
        // Only programs with activities, most days first.
        self::assertCount(2, $rows);
        self::assertSame(
            ['School support', 'Peggy Lucas school', '2', '2.0'],
            $rows->eq(0)->filter('td')->slice(0, 4)->each(static fn($td) => trim($td->text())),
        );
        self::assertSame(
            ['Computer Tuition', 'Peggy Lucas school', '1', '0.5'],
            $rows->eq(1)->filter('td')->slice(0, 4)->each(static fn($td) => trim($td->text())),
        );
        self::assertSame(
            '/admin/activities?program=' . $schoolSupport->getId(),
            $rows->eq(0)->filter('td')->eq(0)->filter('a')->attr('href'),
        );
    }

    /**
     * Distinct people per program, planned included; the volunteer tab has no
     * such column. Beneficiaries are free text, so they print as notes under
     * the program table rather than as a column.
     */
    #[Test]
    public function theProgramTabCountsVolunteersEngagedAndPrintsBeneficiaries(): void
    {
        $client = static::createClient();
        $reading = ProgramFactory::createOne(['name' => 'Reading', 'project' => ProjectFactory::createOne(['name' => 'Olympic School']), 'beneficiariesReached' => '40 pupils in grade 3']);
        $volunteer = VolunteerFactory::createOne();
        ActivityFactory::createMany(2, ['volunteer' => $volunteer, 'program' => $reading]);
        ActivityFactory::createOne(['program' => $reading, 'date' => new \DateTimeImmutable('tomorrow')]);
        ProgramFactory::createOne(['name' => 'Maths']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=program');

        $headers = $crawler->filter('[data-report-panel="screen"] table thead th')->each(static fn($th) => trim($th->text()));
        self::assertContains('Volunteers engaged', $headers);
        $row = $crawler->filter('[data-report-panel="screen"] table tbody tr')->first()->filter('td')->each(static fn($td) => trim($td->text()));
        self::assertSame('2', $row[(int) array_search('Volunteers engaged', $headers, true)]);
        self::assertSame('Olympic School — Reading: 40 pupils in grade 3', trim((string) preg_replace('/\s+/', ' ', $crawler->filter('[data-report-beneficiaries]')->text())));

        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=volunteer');
        self::assertStringNotContainsString('Volunteers engaged', $crawler->filter('[data-report-panel="screen"] table thead')->text());
    }

    /**
     * Mombasa versus Nairobi without adding up project rows by hand, and the
     * name leads to that branch's activities.
     */
    #[Test]
    public function theBranchTabTotalsEachBranchAndLinksToItsActivities(): void
    {
        $client = static::createClient();
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        ActivityFactory::createMany(2, ['volunteer' => VolunteerFactory::new()->withoutStay(), 'project' => ProjectFactory::createOne(['branch' => $mombasa]), 'duration' => ActivityDuration::FullDay]);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::new()->withoutStay(), 'project' => ProjectFactory::createOne(['branch' => BranchFactory::find(['name' => 'Nairobi (HQ)'])]), 'duration' => ActivityDuration::HalfDay]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=branch');

        self::assertSame('By branch', trim($crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]')->text()));
        $screen = $crawler->filter('[data-report-panel="screen"]');
        self::assertSame(
            ['Branch', 'Activities', 'Total days', 'Volunteers engaged', 'Most recent'],
            $screen->filter('thead th')->each(static fn($th) => trim($th->text())),
        );
        $rows = $screen->filter('table tbody tr');
        // Only branches with activities, most days first.
        self::assertCount(2, $rows);
        self::assertSame(['Mombasa', '2', '2.0'], $rows->eq(0)->filter('td')->slice(0, 3)->each(static fn($td) => trim($td->text())));
        self::assertSame(['Nairobi (HQ)', '1', '0.5'], $rows->eq(1)->filter('td')->slice(0, 3)->each(static fn($td) => trim($td->text())));
        self::assertSame(
            '/admin/activities?branch=' . $mombasa->getId(),
            $rows->eq(0)->filter('td')->eq(0)->filter('a')->attr('href'),
        );
    }

    #[Test]
    public function anUnknownTabFallsBackToVolunteersRatherThanFailing(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());

        // `tab[]=project` is the shape that throws if the controller reads the
        // param through InputBag::get() rather than query->all().
        foreach (['bogus', ''] as $value) {
            $crawler = $client->request('GET', '/admin/reports/volunteers?tab=' . $value);
            self::assertResponseIsSuccessful(sprintf('?tab=%s should fall back, not fail', $value));
            self::assertSame('By volunteer', trim($crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]')->text()));
        }

        $crawler = $client->request('GET', '/admin/reports/volunteers?tab[]=project');
        self::assertResponseIsSuccessful();
        self::assertSame('By volunteer', trim($crawler->filter('[data-report-panel="screen"] nav a[aria-current="page"]')->text()));
    }

    #[Test]
    public function switchingTabsStartsOverAtTheFirstPage(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?page=2&perPage=50');

        // Carrying `page` across a tab switch would drop the user on a page the
        // other breakdown may not even have.
        $href = (string) $crawler->filter('[data-report-panel="screen"] nav a')->eq(1)->attr('href');
        self::assertStringContainsString('tab=project', $href);
        self::assertStringContainsString('perPage=50', $href);
        self::assertStringNotContainsString('page=2', $href);
    }

    #[Test]
    public function theBreakdownShowsTwentyFiveRowsPerPageByDefault(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertCount(25, $crawler->filter('[data-report-panel="screen"] table tbody tr'));
        self::assertCount(1, $crawler->filter('[data-report-panel="screen"] [data-pagination]'));
    }

    #[Test]
    public function theBreakdownPageSizeCanBeRaisedToFitEverything(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();
        $client->loginUser(UserFactory::createOne());

        foreach (['perPage=50', 'perPage=all'] as $query) {
            $crawler = $client->request('GET', '/admin/reports/volunteers?' . $query);

            self::assertResponseIsSuccessful();
            self::assertCount(26, $crawler->filter('[data-report-panel="screen"] table tbody tr'), $query);
            // One page means no page links, only the size selector.
            self::assertCount(0, $crawler->filter('[data-report-panel="screen"] [data-pagination]'), $query);
        }
    }

    #[Test]
    public function anUnlistedPageSizeFallsBackToTwentyFive(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?perPage=7');

        self::assertResponseIsSuccessful();
        self::assertCount(25, $crawler->filter('[data-report-panel="screen"] table tbody tr'));
    }

    #[Test]
    public function aPageBeyondTheLastShowsTheLastPageRatherThanAnError(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?page=99');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-report-panel="screen"] table tbody tr'));
    }

    #[Test]
    public function aNonPositivePageShowsTheFirstRatherThanAnError(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?page=-3');

        self::assertResponseIsSuccessful();
        self::assertCount(25, $crawler->filter('[data-report-panel="screen"] table tbody tr'));
    }

    #[Test]
    public function thePrintPanelStillCarriesEveryBreakdownInFull(): void
    {
        // The print-friendly view shipped before the tabs did, handing over
        // every row of every table. Tabbing the screen must not cut that.
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $printPanel = $crawler->filter('[data-report-panel="print"]');
        self::assertCount(10, $printPanel->filter('table')); // nine breakdowns and the period chart's hidden table
        // Project, program and volunteer tables (branch leads, group sits before volunteer): 26 rows each.
        foreach ([1, 2, 5] as $index) {
            self::assertCount(26, $printPanel->filter('table')->eq($index)->filter('tbody tr'));
        }

        self::assertStringContainsString('hidden print:block', (string) $printPanel->attr('class'));
        self::assertStringContainsString('print:hidden', (string) $crawler->filter('[data-report-panel="screen"]')->attr('class'));
    }

    #[Test]
    public function theBreakdownTableCarriesNoActionsColumn(): void
    {
        // These rows are read-only; DataTable's trailing actions column would
        // otherwise show up empty on every row.
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertCount(4, $crawler->filter('[data-report-panel="screen"] table thead th'));
        self::assertCount(4, $crawler->filter('[data-report-panel="screen"] table tbody tr')->eq(0)->filter('td'));
    }

    #[Test]
    public function anEmptyBreakdownRendersNoPageLinksAtAll(): void
    {
        // Guards a real edge in the windowing math: at zero rows the page range
        // computes to [1, 0], which renders a link to page "0" unguarded.
        $client = static::createClient();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-pagination]'));
        self::assertStringNotContainsString('page=0', (string) $client->getResponse()->getContent());
    }

    /**
     * The breakdowns paginate an in-memory array, so the sort has to run over
     * the whole list before pagination — sorting a page would only shuffle the
     * 25 rows already on screen. Number26 is on page 2 unsorted; descending by
     * label has to bring it to the top of page 1.
     */
    #[Test]
    public function sortingSpansTheWholeBreakdownAndNotJustThePage(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?sort=label&direction=desc');

        $firstRow = $crawler->filter('[data-report-panel="screen"] table tbody tr')->first()->text();

        self::assertStringContainsString('Volunteer Number26', $firstRow);
    }

    #[Test]
    public function sortingReversesOnASecondClick(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?sort=label&direction=asc');

        self::assertStringContainsString(
            'Volunteer Number01',
            $crawler->filter('[data-report-panel="screen"] table tbody tr')->first()->text(),
        );
    }

    /**
     * Both tabs expose the same four column keys, so a sort means the same
     * thing on either side and survives the switch — unlike `page`, which is
     * dropped because the other breakdown may not have one.
     */
    #[Test]
    public function aSortSurvivesATabSwitch(): void
    {
        $client = static::createClient();
        $this->summarised(['Ronan Guilloux'], ['Bright Achievers']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?sort=totalDays&direction=desc&page=2');

        $href = (string) $crawler->filter('[data-report-panel="screen"] nav a')->eq(1)->attr('href');

        self::assertStringContainsString('sort=totalDays', $href);
        self::assertStringContainsString('direction=desc', $href);
        self::assertStringNotContainsString('page=2', $href);
    }

    #[Test]
    public function theBreakdownShrugsOffAnUnknownSortColumn(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());

        // Asserted against the real baseline rather than a hard-coded name:
        // the default order is the calculator's totalDays ranking, and these
        // rows all total one day, so what breaks the tie is the order the
        // buckets were filled — by activity date, which the factory randomises.
        $default = $this->firstScreenRow($client->request('GET', '/admin/reports/volunteers'));
        $withJunk = $this->firstScreenRow($client->request('GET', '/admin/reports/volunteers?sort=nonsense&direction=sideways'));

        self::assertResponseIsSuccessful();
        self::assertSame($default, $withJunk);
    }

    /**
     * The print panel hands over both breakdowns complete and in the
     * calculator's own order. A sort is a screen-only affordance; it must not
     * reach the paper copy, which has no headers to click in the first place.
     */
    #[Test]
    public function thePrintPanelIgnoresTheSortAndKeepsItsHeadersPlain(): void
    {
        $client = static::createClient();
        $this->twentySixVolunteers();

        $client->loginUser(UserFactory::createOne());

        $unsorted = $this->firstPrintRow($client->request('GET', '/admin/reports/volunteers'));
        $crawler = $client->request('GET', '/admin/reports/volunteers?sort=label&direction=desc');

        self::assertCount(0, $crawler->filter('[data-report-panel="print"] [data-sort-link]'));
        self::assertCount(1, $crawler->filter('[data-report-panel="screen"] [data-sort-link="label"]'));

        // The screen moved Number26 to the top; the paper copy did not.
        self::assertStringContainsString(
            'Volunteer Number26',
            $crawler->filter('[data-report-panel="screen"] table tbody tr')->first()->text(),
        );
        self::assertSame($unsorted, $this->firstPrintRow($crawler));
    }

    #[Test]
    public function tagsAFutureDatedMostRecentAsPlanned(): void
    {
        $client = static::createClient();
        $nextWeek = new \DateTimeImmutable('+1 week');
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', $nextWeek);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        $cell = $this->mostRecentCells($crawler);
        // The badge is a sibling of the cell text, not baked into it — the
        // date still reads exactly as it does on an unbadged row.
        self::assertStringContainsString($nextWeek->format('j M Y'), $cell->text());
        self::assertSame('Planned', trim($cell->filter('span')->text()));
    }

    #[Test]
    public function leavesAPastMostRecentUnbadged(): void
    {
        $client = static::createClient();
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', new \DateTimeImmutable('-1 week'));

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->mostRecentCells($crawler)->filter('span'));
        self::assertStringNotContainsString('Planned', $this->screenPanel($crawler));
    }

    /**
     * Today's own activities are done, not planned — the same boundary the
     * Activities cards and the "incl. N planned" tile use.
     */
    #[Test]
    public function todayIsNotYetPlanned(): void
    {
        $client = static::createClient();
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', new \DateTimeImmutable('today'));

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->mostRecentCells($crawler)->filter('span'));
    }

    /**
     * A volunteer with history *and* something booked is the ordinary case,
     * and the badge follows "Most recent" rather than the bucket as a whole.
     */
    #[Test]
    public function aBucketMixingPastAndFutureFollowsItsLatestDate(): void
    {
        $client = static::createClient();
        $grace = VolunteerFactory::createOne(['firstName' => 'Grace', 'lastName' => 'Wanjiru']);
        $school = ProjectFactory::createOne(['name' => 'Peggy Lucas school']);
        $activityType = ActivityTypeFactory::createOne();
        $nextWeek = new \DateTimeImmutable('+1 week');

        foreach ([new \DateTimeImmutable('-1 month'), $nextWeek] as $date) {
            ActivityFactory::createOne([
                'volunteer' => $grace,
                'project' => $school,
                'activityType' => $activityType,
                'duration' => ActivityDuration::FullDay,
                'date' => $date,
            ]);
        }

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertResponseIsSuccessful();
        $cell = $this->mostRecentCells($crawler);
        self::assertStringContainsString($nextWeek->format('j M Y'), $cell->text());
        self::assertSame('Planned', trim($cell->filter('span')->text()));
    }

    #[Test]
    public function badgesOnlyTheRowsThatEarnedIt(): void
    {
        $client = static::createClient();
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', new \DateTimeImmutable('+1 week'));
        $this->activityFor('Susan Njoki', 'Beyond Zero clinic', new \DateTimeImmutable('-1 week'));

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        self::assertCount(2, $crawler->filter('[data-report-panel="screen"] table tbody tr'));
        self::assertCount(1, $this->mostRecentCells($crawler)->filter('span'));
    }

    #[Test]
    public function tagsThePlannedRowOnTheProjectBreakdownToo(): void
    {
        $client = static::createClient();
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', new \DateTimeImmutable('+1 week'));

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=project');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Peggy Lucas school', $this->screenPanel($crawler));
        self::assertSame('Planned', trim($this->mostRecentCells($crawler)->filter('span')->text()));
    }

    /**
     * The print panel is a second render of the same rows, so it gets the
     * badge too — and it must land on every breakdown, not just the tab that
     * happened to be on screen.
     */
    #[Test]
    public function thePlannedTagReachesEveryTableInThePrintPanel(): void
    {
        $client = static::createClient();
        $this->activityFor('Grace Wanjiru', 'Peggy Lucas school', new \DateTimeImmutable('+1 week'));

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers');

        $printTables = $crawler->filter('[data-report-panel="print"] table');
        self::assertCount(10, $printTables);
        // "Most recent" is the last column on every activity table. Left out:
        // the source table (index 6), which covers this year only, and a week
        // ahead falls in the next one in late December; and the month table
        // (index 9, after its chart), which tags the month itself, in its
        // first column.
        foreach ([0, 1, 2, 3, 4, 5, 7] as $index) {
            self::assertSame(
                'Planned',
                trim($printTables->eq($index)->filter('tbody tr td:last-child span')->text()),
                sprintf('print table %d', $index),
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function tabs(): iterable
    {
        yield 'volunteer' => ['volunteer'];
        yield 'project' => ['project'];
        yield 'program' => ['program'];
        yield 'activity type' => ['type'];
        yield 'escort' => ['escort'];
        yield 'branch' => ['branch'];
        yield 'beneficiary group' => ['group'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('tabs')]
    public function theMostRecentDateLinksToItsActivity(string $tab): void
    {
        $client = static::createClient();
        $shared = [
            'volunteer' => VolunteerFactory::createOne(),
            'program' => ProgramFactory::createOne(),
            'activityType' => ActivityTypeFactory::createOne(),
            'escorts' => [EscortFactory::createOne()],
        ];
        ActivityFactory::createOne($shared + ['date' => new \DateTimeImmutable('2026-08-03')]);
        $latest = ActivityFactory::createOne($shared + ['date' => new \DateTimeImmutable('2026-08-10')]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/reports/volunteers?tab=' . $tab);

        $link = $crawler->filter('[data-report-panel="screen"] table tbody a[href^="/admin/activities/"][href$="/edit"]');
        self::assertCount(1, $link);
        self::assertSame('/admin/activities/' . $latest->getId() . '/edit', $link->attr('href'));
        self::assertSame('10 Aug 2026', trim($link->text()));
    }

    /** The "Most recent" cells of the on-screen breakdown — the badge's home. */
    private function mostRecentCells(Crawler $crawler): Crawler
    {
        // Last on every tab; its position varies with the tab's columns.
        return $crawler->filter('[data-report-panel="screen"] table tbody tr td:last-child');
    }

    private function activityFor(string $fullName, string $projectName, \DateTimeImmutable $date): void
    {
        [$firstName, $lastName] = explode(' ', $fullName, 2);
        ActivityFactory::createOne([
            'volunteer' => VolunteerFactory::createOne(['firstName' => $firstName, 'lastName' => $lastName]),
            'project' => ProjectFactory::createOne(['name' => $projectName]),
            'activityType' => ActivityTypeFactory::createOne(),
            'duration' => ActivityDuration::FullDay,
            'date' => $date,
        ]);
    }

    private function firstScreenRow(Crawler $crawler): string
    {
        return $crawler->filter('[data-report-panel="screen"] table tbody tr')->first()->text();
    }

    private function firstPrintRow(Crawler $crawler): string
    {
        return $crawler->filter('[data-report-panel="print"] table tbody tr')->first()->text();
    }

    /**
     * @param list<string> $volunteerNames
     * @param list<string> $projectNames
     */
    private function summarised(array $volunteerNames, array $projectNames): void
    {
        $activityType = ActivityTypeFactory::createOne();
        foreach ($volunteerNames as $index => $fullName) {
            [$firstName, $lastName] = explode(' ', $fullName, 2);
            ActivityFactory::createOne([
                'volunteer' => VolunteerFactory::createOne(['firstName' => $firstName, 'lastName' => $lastName]),
                'project' => ProjectFactory::createOne(['name' => $projectNames[$index] ?? 'Some project']),
                'activityType' => $activityType,
                'duration' => ActivityDuration::FullDay,
            ]);
        }
    }

    /** Twenty-six volunteers on twenty-six projects — one row past a full page. */
    private function twentySixVolunteers(): void
    {
        $activityType = ActivityTypeFactory::createOne();
        for ($i = 1; $i <= 26; ++$i) {
            ActivityFactory::createOne([
                'volunteer' => VolunteerFactory::createOne(['firstName' => 'Volunteer', 'lastName' => sprintf('Number%02d', $i)]),
                'project' => ProjectFactory::createOne(['name' => sprintf('Project %02d', $i)]),
                'activityType' => $activityType,
                'duration' => ActivityDuration::FullDay,
            ]);
        }
    }

    private function screenPanel(Crawler $crawler): string
    {
        return $crawler->filter('[data-report-panel="screen"]')->text();
    }
}
