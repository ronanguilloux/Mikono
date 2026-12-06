<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\BranchFactory;
use App\Factory\AchievementFactory;
use App\Factory\ActivityFactory;
use App\Factory\ActivityTypeFactory;
use App\Factory\EscortFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class DashboardControllerTest extends WebTestCase
{
    #[Test]
    public function showsTodaysRosterGroupedByProjectWithTheEscortLine(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne([
            'date' => new \DateTimeImmutable('today'),
            'volunteer' => VolunteerFactory::createOne(['firstName' => 'Naomi', 'lastName' => 'Cherop']),
            'project' => ProjectFactory::createOne(['name' => 'UCESCO HQ']),
            'activityType' => ActivityTypeFactory::createOne(['name' => 'Orientation']),
            'escorts' => [EscortFactory::createOne(['name' => 'Mrs Achola'])],
        ]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', "Today's roster");
        self::assertSelectorTextContains('body', 'UCESCO HQ');
        self::assertSelectorTextContains('body', 'Orientation');
        self::assertSelectorTextContains('body', 'Naomi Cherop');
        self::assertSelectorTextContains('body', 'Accompanied by Mrs Achola');
    }

    #[Test]
    public function offersTomorrowsRosterAsACopyableWhatsAppMessage(): void
    {
        $client = static::createClient();
        $tomorrow = new \DateTimeImmutable('today')->modify('+1 day');
        ActivityFactory::createOne([
            'date' => $tomorrow,
            'volunteer' => VolunteerFactory::createOne(['firstName' => 'Grace', 'lastName' => 'Wanjiru']),
            'project' => ProjectFactory::createOne(['name' => 'Peggy Lucas school']),
            'activityType' => ActivityTypeFactory::createOne(['name' => 'School support']),
            'escorts' => [EscortFactory::createOne(['name' => 'Ms Njeri'])],
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', "Tomorrow's roster");

        $text = $crawler->filter('[data-clipboard-target="source"]')->text();
        self::assertStringContainsString('📍 Peggy Lucas school (School support)', $text);
        self::assertStringContainsString('- Grace Wanjiru', $text);
        self::assertStringContainsString('Accompanied by: Ms Njeri', $text);
        // The VM writes her own opening line — the app generates schedule only.
        self::assertStringNotContainsString('Good morning', $text);

        // "+ Plan activity" opens the batch form already dated tomorrow.
        self::assertSame(
            1,
            $crawler->filter(sprintf('a[href="/admin/activities/new?date=%s"]', $tomorrow->format('Y-m-d')))->count(),
        );
    }

    #[Test]
    public function listsQuietProjectsWithAWayToAssignVolunteersToThem(): void
    {
        $client = static::createClient();
        $project = ProjectFactory::createOne(['name' => 'Mtwapa Youth Centre']);
        ActivityFactory::createOne([
            'date' => new \DateTimeImmutable('today')->modify('-58 days'),
            'project' => $project,
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Projects needing volunteers');
        self::assertSelectorTextContains('body', 'Mtwapa Youth Centre');
        self::assertSelectorTextContains('body', '58 days');
        self::assertSame(
            1,
            $crawler->filter(sprintf('a[href="/admin/activities/new?project=%d"]', $project->getId()))->count(),
        );
    }

    #[Test]
    public function capsBothProjectBlocksAtTenWithoutOverlapAndLinksToTheReport(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        for ($i = 1; $i <= 11; ++$i) {
            ActivityFactory::createOne(['date' => $today->modify("-{$i} days"), 'project' => ProjectFactory::createOne(['name' => "Recent {$i}"])]);
            ActivityFactory::createOne(['date' => $today->modify(sprintf('-%d days', 30 + $i)), 'project' => ProjectFactory::createOne(['name' => "Quiet {$i}"])]);
        }

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $names = static fn(string $heading): array => $crawler
            ->filter(sprintf('section[aria-labelledby="%s"] li a.block', $heading))
            ->each(static fn($link): string => $link->text());

        self::assertSame(array_map(static fn(int $i): string => "Recent {$i}", range(1, 10)), $names('recent-projects-heading'));
        // Longest quiet first, so "Quiet 11" leads and "Quiet 1" drops off.
        self::assertSame(array_map(static fn(int $i): string => "Quiet {$i}", range(11, 2)), $names('quiet-projects-heading'));
        self::assertSame(1, $crawler->filter('section[aria-labelledby="recent-projects-heading"] a[href="/admin/reports/projects?sort=lastActivity&direction=desc"]')->count());
        self::assertSame(1, $crawler->filter('section[aria-labelledby="quiet-projects-heading"] a[href="/admin/reports/projects"]')->count());
    }

    #[Test]
    public function tagsARecentProjectWhoseLatestActivityIsStillToCome(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne([
            'date' => new \DateTimeImmutable('today')->modify('+3 days'),
            'project' => ProjectFactory::createOne(['name' => 'Kibera Library']),
        ]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertSelectorTextContains('section[aria-labelledby="recent-projects-heading"] li', 'Kibera Library');
        self::assertSelectorTextContains('section[aria-labelledby="recent-projects-heading"] li', 'Planned');
    }

    #[Test]
    public function listsAProjectNeverVisitedFromTheDayItIsAdded(): void
    {
        $client = static::createClient();
        ProjectFactory::createOne(['name' => 'Nyali Beach']);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#quiet-projects-heading + p', 'Never visited');
        self::assertSelectorTextContains('section[aria-labelledby="quiet-projects-heading"] li', 'Nyali Beach');
        self::assertSelectorTextContains('section[aria-labelledby="quiet-projects-heading"] li', 'added today');
        self::assertSelectorTextContains('section[aria-labelledby="quiet-projects-heading"] li', 'Never visited');
    }

    #[Test]
    public function neverListsAVolunteerAsNeedingAttention(): void
    {
        // Volunteers come for a few weeks and then leave — one who has stopped
        // appearing has usually finished, not lapsed.
        $client = static::createClient();
        ActivityFactory::createOne([
            'date' => new \DateTimeImmutable('today')->modify('-70 days'),
            'volunteer' => VolunteerFactory::createOne(['firstName' => 'Long', 'lastName' => 'Gone']),
        ]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('body', 'Long Gone');
    }

    #[Test]
    public function assignVolunteersOpensTheBatchFormOnThatProjectsOnlyProgram(): void
    {
        $client = static::createClient();
        $program = ProgramFactory::createOne(['project' => ProjectFactory::createOne(['name' => 'Nyali Beach'])]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/new?project=%d', $program->getProject()?->getId()));

        self::assertResponseIsSuccessful();
        self::assertSame(
            $program->getId(),
            (int) $crawler->filter('#batch_activity_form_program option[selected]')->attr('value'),
        );
    }

    /** Two programs at the project: which one is the VM's call, not ours. */
    #[Test]
    public function assignVolunteersLeavesTheChoiceWhenTheProjectRunsSeveralPrograms(): void
    {
        $client = static::createClient();
        $project = ProjectFactory::createOne();
        ProgramFactory::createMany(2, ['project' => $project]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/new?project=%d', $project->getId()));

        self::assertResponseIsSuccessful();
        // Only the placeholder is selected, as on an empty form.
        self::assertSame('', $crawler->filter('#batch_activity_form_program option[selected]')->attr('value'));
    }

    #[Test]
    public function showsPlaceholdersWhenThereIsNothingToDo(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['fullName' => 'Ronan Guilloux']));
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ronan Guilloux');
        self::assertSelectorTextContains('body', 'Nothing logged for today yet');
        self::assertSelectorTextContains('body', 'Nothing planned for tomorrow yet');
        self::assertSelectorTextContains('body', 'Every active project has been visited');
    }

    #[Test]
    public function requiresLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/login');
    }

    #[Test]
    public function remindsOfABirthdayTodayWithALinkToTheVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne([
            'firstName' => 'Nadia',
            'dateOfBirth' => new \DateTimeImmutable('today')->modify('-30 years'),
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#reminders-heading', 'Reminders');
        self::assertSelectorTextContains('[data-birthday-days="0"]', "It's Nadia's birthday today!");
        self::assertSame(
            sprintf('/admin/volunteers/%d', $volunteer->getId()),
            $crawler->filter('[data-birthday-days="0"] a')->attr('href'),
        );
    }

    #[Test]
    public function hidesTheRemindersPanelWhenNothingIsDue(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['dateOfBirth' => new \DateTimeImmutable('today')->modify('-30 years +4 days')]);
        VolunteerFactory::createOne(['dateOfBirth' => null]);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#reminders-heading');
    }

    #[Test]
    public function remindsOfAnArrivalTomorrowWithTheVolunteerAndBranch(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Amani', 'lastName' => 'Otieno']);
        $tomorrow = new \DateTimeImmutable('today')->modify('+1 day');
        StayFactory::createOne(['volunteer' => $volunteer, 'startDate' => $tomorrow, 'endDate' => $tomorrow->modify('+2 weeks')]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#reminders-heading', 'Reminders');
        self::assertSelectorTextContains('[data-arrival-days="1"]', 'Amani Otieno');
        self::assertSelectorTextContains('[data-arrival-heading]', 'Arriving tomorrow at Nairobi (HQ)');
        self::assertSame(
            sprintf('/admin/volunteers/%d', $volunteer->getId()),
            $crawler->filter('[data-arrival-days="1"] a')->attr('href'),
        );
    }

    #[Test]
    public function remindsOfAStayEndingTodayWithALinkToTheStay(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Margarita', 'lastName' => 'Garcia']);
        $today = new \DateTimeImmutable('today');
        $stay = StayFactory::createOne(['volunteer' => $volunteer, 'startDate' => $today->modify('-2 weeks'), 'endDate' => $today]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertSelectorTextContains('[data-departure-days="0"]', "Today is Margarita's last day at Nairobi (HQ)");
        self::assertSame(
            sprintf('/admin/stays/%d', $stay->getId()),
            $crawler->filter('[data-departure-days="0"]')->selectLink('See the stay →')->attr('href'),
        );
    }

    #[Test]
    public function groupsArrivalsByBranchThenDaysAway(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        foreach ([['Amani', 'Nairobi (HQ)', 1], ['Baraka', 'Mombasa', 3], ['Chausiku', 'Mombasa', 3]] as [$name, $branch, $days]) {
            $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => $name, 'lastName' => null]);
            $start = $today->modify("+{$days} days");
            StayFactory::createOne(['volunteer' => $volunteer, 'branch' => BranchFactory::find(['name' => $branch]), 'startDate' => $start, 'endDate' => $start->modify('+2 weeks')]);
        }

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertSame(
            ['Arriving in 3 days at Mombasa', 'Arriving tomorrow at Nairobi (HQ)'],
            $crawler->filter('[data-arrival-heading]')->each(static fn($h) => trim((string) preg_replace('/\s+/', ' ', $h->text()))),
        );
        self::assertSame(
            [2, 1],
            $crawler->filter('[data-arrival-heading] + ul')->each(static fn($ul) => $ul->filter('[data-arrival-days]')->count()),
        );
    }

    #[Test]
    public function remindsOfAnAchievementAnniversaryWithLinksToTheVolunteerAndProject(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Nadia']);
        $project = ProjectFactory::createOne(['name' => 'Project X']);
        AchievementFactory::createOne([
            'stay' => StayFactory::new(['volunteer' => $volunteer]),
            'project' => $project,
            'title' => 'Building a Library',
            'achievedOn' => new \DateTimeImmutable('today')->modify('-1 year'),
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-anniversary-days="0"]', 'One year ago today, Nadia achieved “Building a Library” as part of the Project X project in Nairobi (HQ). A lasting difference');
        self::assertSame(
            [sprintf('/admin/volunteers/%d', $volunteer->getId()), sprintf('/admin/projects/%d', $project->getId())],
            $crawler->filter('[data-anniversary-days="0"] a')->each(static fn($a) => $a->attr('href')),
        );
    }

    #[Test]
    public function showsEachBranchsWeeksAheadAgainstItsCapacity(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $mombasa->setCapacity(1);
        save($mombasa);
        foreach ([1, 2] as $ignored) {
            StayFactory::createOne([
                'volunteer' => VolunteerFactory::new()->withoutStay(),
                'branch' => $mombasa,
                'startDate' => $today,
                'endDate' => $today->modify('+20 days'),
            ]);
        }
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin');

        $chart = $crawler->filter('[data-occupancy] figure')->reduce(static fn($figure): bool => str_contains($figure->filter('figcaption')->text(), 'Mombasa'));
        self::assertCount(1, $chart);
        self::assertStringContainsString('Over capacity from the week of ' . $today->modify('monday this week')->format('j M'), $chart->text());
        self::assertCount(1, $chart->filter('[data-limit]'));
        self::assertSame('2', $chart->filter('table tbody tr')->first()->filter('td')->text());
        self::assertSame(sprintf('/admin/branches/%d', $mombasa->getId()), $chart->filter('figcaption a')->attr('href'));
    }
}
