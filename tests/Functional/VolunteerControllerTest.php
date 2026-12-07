<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Volunteer;
use App\Enum\ActivityDuration;
use App\Enum\Gender;
use App\Factory\ActivityFactory;
use App\Factory\BeneficiaryGroupFactory;
use App\Factory\BranchFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\SkillFactory;
use App\Factory\SourceFactory;
use App\Factory\VolunteerAccountFactory;
use App\Factory\VolunteerFactory;
use App\Repository\SkillRepository;
use App\Repository\SourceRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class VolunteerControllerTest extends WebTestCase
{
    use ReadsListExports;

    #[Test]
    public function theExportCarriesTheOnScreenSortOrEveryRowInDefaultOrder(): void
    {
        $client = static::createClient();
        VolunteerFactory::new()->inactive()->create(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        $client->loginUser(UserFactory::createOne());

        $sorted = self::exportedRows($client, '/admin/volunteers/export.csv?sort=name&direction=asc');
        self::assertSame(['Aisha Achieng', 'Zawadi Zuma'], array_column($sorted, 0));

        // The default order is present first, and the status column says so.
        $whole = self::exportedRows($client, '/admin/volunteers/export.csv');
        self::assertSame(['Zawadi Zuma', 'Aisha Achieng'], array_column($whole, 0));
        self::assertSame(['Present', 'Past'], array_column($whole, 3));
    }

    /**
     * The search matches the full name or the email, ignoring case, and
     * reaches the export through the shared listQueryBuilder(). A last name
     * is optional (ADR 0014), so a first-name-only volunteer must still match.
     */
    #[Test]
    public function theIndexAndExportSearchByNameOrEmail(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge', 'email' => 'aisha@example.org']);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma', 'email' => 'z.zuma@example.org']);
        VolunteerFactory::createOne(['firstName' => 'Kip', 'lastName' => null, 'email' => null]);
        $client->loginUser(UserFactory::createOne());

        foreach (['aisha nj' => ['Aisha Njoroge'], 'ZUMA@' => ['Zawadi Zuma'], 'kip' => ['Kip'], 'example' => ['Aisha Njoroge', 'Zawadi Zuma']] as $q => $expected) {
            $crawler = $client->request('GET', '/admin/volunteers?q=' . urlencode($q));
            self::assertResponseIsSuccessful();
            $names = $crawler->filter('table tbody tr')->each(static fn($row): string => trim($row->filter('td')->first()->text()));
            sort($names);
            self::assertSame($expected, $names, sprintf('q=%s', $q));
        }

        $crawler = $client->request('GET', '/admin/volunteers?q=nobody');
        self::assertCount(0, $crawler->filter('table tbody tr td a'));
        self::assertSelectorTextContains('body', 'No volunteers match “nobody”.');

        // A LIKE wildcard is looked up literally, not as "anything".
        $crawler = $client->request('GET', '/admin/volunteers?q=%25');
        self::assertSelectorTextContains('body', 'No volunteers match');

        self::assertSame(['Zawadi Zuma'], array_column(self::exportedRows($client, '/admin/volunteers/export.csv?q=zuma'), 0));
    }

    #[Test]
    public function theSourceFilterNarrowsTheListAndItsExportAndCombinesWithSkill(): void
    {
        $client = static::createClient();
        $tikTok = SourceFactory::find(['name' => 'TikTok']);
        $plumbing = SkillFactory::createOne(['name' => 'Plumbing']);
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge', 'sources' => [$tikTok], 'skills' => [$plumbing]]);
        VolunteerFactory::createOne(['firstName' => 'Baraka', 'lastName' => 'Otieno', 'sources' => [$tikTok]]);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers?source={$tikTok->getId()}");
        self::assertSame(['Aisha Njoroge', 'Baraka Otieno'], $crawler->filter('table tbody tr')->each(static fn($row): string => trim($row->filter('td')->first()->text())));
        self::assertSame(['Aisha Njoroge', 'Baraka Otieno'], array_column(self::exportedRows($client, "/admin/volunteers/export.csv?source={$tikTok->getId()}"), 0));

        $crawler = $client->request('GET', "/admin/volunteers?source={$tikTok->getId()}&skill={$plumbing->getId()}");
        self::assertSame(['Aisha Njoroge'], $crawler->filter('table tbody tr')->each(static fn($row): string => trim($row->filter('td')->first()->text())));

        $client->request('GET', "/admin/volunteers?source={$tikTok->getId()}&q=zuma");
        self::assertSelectorTextContains('body', 'No volunteers match these filters.');

        // Malformed or unknown input degrades to no filter (ADR 0023).
        foreach (['/admin/volunteers?source[]=1', '/admin/volunteers?source=abc', '/admin/volunteers?source=999999'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(3, $crawler->filter('table tbody tr'), $url);
        }
    }

    #[Test]
    public function theSkillFilterNarrowsTheListAndItsExport(): void
    {
        $client = static::createClient();
        $plumbing = SkillFactory::createOne(['name' => 'Plumbing']);
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge', 'skills' => [$plumbing]]);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers?skill={$plumbing->getId()}");
        self::assertSame(['Aisha Njoroge'], $crawler->filter('table tbody tr')->each(static fn($row): string => trim($row->filter('td')->first()->text())));
        self::assertSame(['Aisha Njoroge'], array_column(self::exportedRows($client, "/admin/volunteers/export.csv?skill={$plumbing->getId()}"), 0));

        $crawler = $client->request('GET', "/admin/volunteers?skill={$plumbing->getId()}&q=zuma");
        self::assertSelectorTextContains('body', 'No volunteers match “zuma” with Plumbing.');

        // Malformed or unknown input degrades to no filter (ADR 0023).
        foreach (['/admin/volunteers?skill[]=1', '/admin/volunteers?skill=abc', '/admin/volunteers?skill=999999'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(2, $crawler->filter('table tbody tr'), $url);
        }
    }

    /**
     * Status and branch read stays (ADR 0026); together they mean the same stay.
     */
    #[Test]
    public function theStatusAndBranchFiltersNarrowTheListAndItsExport(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $nairobi = BranchFactory::find(['name' => 'Nairobi (HQ)']);
        $aisha = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        StayFactory::createOne(['volunteer' => $aisha, 'branch' => $mombasa, 'startDate' => $today->modify('-1 week'), 'endDate' => $today->modify('+1 week')]);
        // Active at Nairobi now, at Mombasa once: not an active Mombasa volunteer.
        $baraka = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Baraka', 'lastName' => 'Otieno']);
        StayFactory::createOne(['volunteer' => $baraka, 'branch' => $nairobi, 'startDate' => $today->modify('-1 week'), 'endDate' => $today->modify('+1 week')]);
        StayFactory::createOne(['volunteer' => $baraka, 'branch' => $mombasa, 'startDate' => $today->modify('-3 months'), 'endDate' => $today->modify('-2 months')]);
        $zawadi = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        StayFactory::createOne(['volunteer' => $zawadi, 'branch' => $mombasa, 'startDate' => $today->modify('-3 months'), 'endDate' => $today->modify('-2 months')]);
        // Past at Nairobi, coming back to Mombasa: upcoming, and only at Mombasa.
        $chege = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Chege', 'lastName' => 'Kamau']);
        StayFactory::createOne(['volunteer' => $chege, 'branch' => $nairobi, 'startDate' => $today->modify('-3 months'), 'endDate' => $today->modify('-2 months')]);
        StayFactory::createOne(['volunteer' => $chege, 'branch' => $mombasa, 'startDate' => $today->modify('+1 day'), 'endDate' => $today->modify('+3 weeks')]);
        VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Neema', 'lastName' => 'Wafula']);
        $client->loginUser(UserFactory::createOne());

        $names = static fn(string $url): array => $client->request('GET', $url)
            ->filter('table tbody tr td:first-child')->each(static fn($cell): string => trim($cell->text()));

        foreach ([
            'status=present' => ['Aisha Njoroge', 'Baraka Otieno'],
            'status=upcoming' => ['Chege Kamau'],
            'status=past' => ['Zawadi Zuma'],
            'status=none' => ['Neema Wafula'],
            "branch={$mombasa->getId()}" => ['Chege Kamau', 'Aisha Njoroge', 'Baraka Otieno', 'Zawadi Zuma'],
            "status=present&branch={$mombasa->getId()}" => ['Aisha Njoroge'],
            "status=upcoming&branch={$mombasa->getId()}" => ['Chege Kamau'],
            "status=upcoming&branch={$nairobi->getId()}" => [],
            "status=past&branch={$mombasa->getId()}" => ['Zawadi Zuma'],
            "status=none&branch={$mombasa->getId()}" => [],
        ] as $query => $expected) {
            if ([] === $expected) {
                $client->request('GET', "/admin/volunteers?{$query}");
                self::assertSelectorTextContains('body', 'No volunteers match these filters.');
            } else {
                self::assertSame($expected, $names("/admin/volunteers?{$query}&sort=name"), $query);
            }
            self::assertSame($expected, array_column(self::exportedRows($client, "/admin/volunteers/export.csv?{$query}&sort=name"), 0), $query);
        }

        // Malformed or unknown input degrades to no filter (ADR 0023).
        // The retired active/inactive values included.
        foreach (['status[]=present', 'status=foo', 'status=active', 'status=inactive', 'branch[]=1', 'branch=abc', 'branch=999999'] as $query) {
            $crawler = $client->request('GET', "/admin/volunteers?{$query}");
            self::assertResponseIsSuccessful();
            self::assertCount(5, $crawler->filter('table tbody tr'), $query);
        }
    }

    /**
     * The search rides along on the sort links, and a new search drops `page`.
     */
    #[Test]
    public function theSearchSurvivesASortAndResetsThePage(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/volunteers?q=aisha&page=2&perPage=10');
        self::assertStringContainsString('q=aisha', (string) $crawler->filter('table thead th a')->first()->attr('href'));

        $form = $crawler->filter('form[data-volunteer-search]');
        self::assertSame('aisha', $form->filter('input[name=q]')->attr('value'));
        self::assertCount(0, $form->filter('input[name=page]'));
        self::assertCount(1, $form->filter('input[name=perPage]'));
    }

    /** ADR 0023: an unusable search is no search, never an error. */
    #[Test]
    public function theIndexShrugsOffAnUnusableSearch(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(3);
        $client->loginUser(UserFactory::createOne());

        foreach (['/admin/volunteers?q=', '/admin/volunteers?q=%20%20', '/admin/volunteers?q[]=x'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(3, $crawler->filter('table tbody tr'), sprintf('%s should not filter', $url));
        }
    }

    #[Test]
    public function indexListsSeededVolunteers(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers');

        self::assertResponseIsSuccessful();
        $link = $crawler->filter('table tbody a')->reduce(static fn($a) => 'Aisha Njoroge' === trim($a->text()));
        self::assertCount(1, $link);
        self::assertSame(sprintf('/admin/volunteers/%d', $volunteer->getId()), $link->attr('href'));
    }

    /**
     * Volunteers leave after a few weeks, so someone who finished their stint
     * shouldn't sit between two people working this week. Nobody is hidden —
     * status only decides the default order, and the Status header sorts the
     * same way.
     */
    #[Test]
    public function theIndexListsVolunteersByStatusThenName(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::new()->inactive()->create(['firstName' => 'Kioko', 'lastName' => 'Kamau']);
        $upcoming = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Mercy', 'lastName' => 'Mwangi']);
        StayFactory::createOne(['volunteer' => $upcoming, 'startDate' => $today->modify('+1 day'), 'endDate' => $today->modify('+1 week')]);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        $client->loginUser(UserFactory::createOne());

        // By name alone the order would be exactly reversed.
        $expected = ['Zawadi Zuma', 'Mercy Mwangi', 'Kioko Kamau', 'Aisha Achieng'];
        foreach (['/admin/volunteers', '/admin/volunteers?sort=status'] as $url) {
            $names = $client->request('GET', $url)
                ->filter('table tbody tr td:first-child')->each(static fn($cell): string => trim($cell->text()));
            self::assertSame($expected, $names, $url);
        }
        self::assertSame(['Present', 'Upcoming', 'Past', 'No stay'], array_column(self::exportedRows($client, '/admin/volunteers/export.csv'), 3));
    }

    #[Test]
    public function newWithValidDataPersistsAndRedirects(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers/new');

        $form = $crawler->selectButton('Save')->form([
            'volunteer_form[firstName]' => 'Grace',
            'volunteer_form[lastName]' => 'Wanjiru',
            'volunteer_form[email]' => 'grace@example.org',
        ]);
        $client->submit($form);

        // Straight on to the stay, which carries the branch, rather than back
        // to the list where the VM had to find the volunteer again.
        $volunteer = VolunteerFactory::find(['email' => 'grace@example.org']);
        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}/stays/new");
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Add a stay for Grace Wanjiru');
        self::assertSelectorTextContains('body', 'Grace Wanjiru was added. Now add their stay');
    }

    #[Test]
    public function aNewVolunteerGetsTheirBranchInTheNextStep(): void
    {
        $client = static::createClient();
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/volunteers/new');
        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[firstName]' => 'Grace',
            'volunteer_form[lastName]' => 'Wanjiru',
        ]));
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) $mombasa->getId(),
            'stay_form[startDate]' => '2026-09-01',
            'stay_form[endDate]' => '2026-09-30',
        ]));

        $volunteer = VolunteerFactory::find(['firstName' => 'Grace', 'lastName' => 'Wanjiru']);
        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-stays]', 'Mombasa');
    }

    #[Test]
    public function newWithInvalidDataIsUnprocessableAndReshowsErrors(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers/new');

        $form = $crawler->selectButton('Save')->form([
            'volunteer_form[firstName]' => '',
            'volunteer_form[lastName]' => '',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
    }

    #[Test]
    public function showDisplaysVolunteerDetailsAndTimeline(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge', 'notes' => 'Fluent in Swahili.']);
        ActivityFactory::createOne([
            'volunteer' => $volunteer,
            'date' => new \DateTimeImmutable('yesterday'),
            'duration' => ActivityDuration::FullDay,
        ]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aisha Njoroge');
        self::assertSelectorTextContains('body', 'Fluent in Swahili.');
        self::assertSelectorTextContains('body', 'Activities logged');
        self::assertSelectorTextContains('body', 'Full day');
    }

    #[Test]
    public function showSaysWhoAddedAndLastEditedTheVolunteer(): void
    {
        $client = static::createClient();
        $vm = UserFactory::createOne(['fullName' => 'Zara Manager']);
        $admin = UserFactory::new()->admin()->create(['fullName' => 'Edna Admin']);
        $untracked = VolunteerFactory::createOne(['firstName' => 'Baraka']);

        $client->loginUser($vm);
        $crawler = $client->request('GET', '/admin/volunteers/new');
        $client->submit($crawler->selectButton('Save')->form(['volunteer_form[firstName]' => 'Grace']));
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $id = $entityManager->createQuery('SELECT v.id FROM ' . Volunteer::class . " v WHERE v.firstName = 'Grace'")->getSingleScalarResult();
        // Stored to the second: backdate the creation so the edit is later.
        $entityManager->createQuery('UPDATE ' . Volunteer::class . ' v SET v.createdAt = :past')
            ->setParameter('past', new \DateTimeImmutable('2026-09-01 10:00'))
            ->execute();

        $client->loginUser($admin);
        $crawler = $client->request('GET', "/admin/volunteers/{$id}/edit");
        $client->submit($crawler->selectButton('Save')->form(['volunteer_form[phone][number]' => '+254711111111']));

        $crawler = $client->request('GET', "/admin/volunteers/{$id}");
        $authors = $crawler->filter('[data-volunteer-authors]');
        self::assertMatchesRegularExpression('/^Added by Zara Manager on 1 September 2026 · last edited by Edna Admin on \d+ \w+ \d{4}$/', $authors->text());
        self::assertCount(1, $authors->filter("a[href=\"/admin/users/{$vm->getId()}\"]"));

        // A VM sees the names but not links to the admin-only user page.
        $client->loginUser($vm);
        $crawler = $client->request('GET', "/admin/volunteers/{$id}");
        self::assertStringContainsString('Added by Zara Manager', $crawler->filter('[data-volunteer-authors]')->text());
        self::assertCount(0, $crawler->filter('[data-volunteer-authors] a'));

        // Nobody signed in when this one was written: no line at all.
        $client->request('GET', "/admin/volunteers/{$untracked->getId()}");
        self::assertSelectorNotExists('[data-volunteer-authors]');
    }

    /**
     * Days on site count the stay up to today; days logged count distinct
     * past activity dates — a doubled day once, "Other" too, planned never.
     */
    #[Test]
    public function showDerivesDaysOnSiteAndDaysLogged(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        StayFactory::createOne([
            'volunteer' => $volunteer,
            'startDate' => $today->modify('-9 days'),
            'endDate' => $today->modify('+5 days'),
        ]);
        ActivityFactory::createMany(2, ['volunteer' => $volunteer, 'date' => $today->modify('-3 days'), 'duration' => ActivityDuration::FullDay]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => $today->modify('-2 days'), 'duration' => ActivityDuration::Other, 'durationOther' => '2 hours']);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => $today->modify('+3 days')]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-days-on-site]', '10');
        self::assertSelectorTextSame('[data-days-logged]', '2');
    }

    /**
     * Per program and per project: this volunteer's past activities and
     * distinct days, everyone engaged there, and the program's beneficiaries.
     * A planned activity counts nowhere.
     */
    #[Test]
    public function showSummarizesImpactPerProgramAndProject(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $project = ProjectFactory::createOne(['name' => 'Olympic School']);
        $reading = ProgramFactory::createOne(['name' => 'Reading', 'project' => $project, 'beneficiariesReached' => '40 pupils in grade 3', 'beneficiaryGroups' => [BeneficiaryGroupFactory::createOne(['name' => 'Young Adults'])]]);
        $maths = ProgramFactory::createOne(['name' => 'Maths', 'project' => $project]);
        $volunteer = VolunteerFactory::createOne();
        ActivityFactory::createMany(2, ['volunteer' => $volunteer, 'program' => $reading, 'date' => $today->modify('-3 days')]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'program' => $maths, 'date' => $today->modify('-2 days')]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'program' => $reading, 'date' => $today->modify('+2 days')]);
        ActivityFactory::createOne(['program' => $reading, 'date' => $today->modify('-1 day')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        self::assertResponseIsSuccessful();
        $programs = $crawler->filter('[data-impact-program]');
        self::assertCount(2, $programs);
        $first = $programs->first();
        self::assertStringContainsString('Olympic School — Reading', $first->text());
        self::assertSame(['2', '1', '2', 'Young Adults 40 pupils in grade 3'], [
            $first->filter('[data-impact-count]')->text(),
            $first->filter('[data-impact-days]')->text(),
            $first->filter('[data-impact-engaged]')->text(),
            $first->filter('[data-impact-beneficiaries]')->text(),
        ]);
        self::assertSame('—', $programs->last()->filter('[data-impact-beneficiaries]')->text());
        $project = $crawler->filter('[data-impact-project]');
        self::assertCount(1, $project);
        self::assertSame(['3', '2', '2'], [
            $project->filter('[data-impact-count]')->text(),
            $project->filter('[data-impact-days]')->text(),
            $project->filter('[data-impact-engaged]')->text(),
        ]);
    }

    #[Test]
    public function showTagsAFutureActivityAsPlanned(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('+1 week')]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Planned');
    }

    #[Test]
    public function showLinksToTheVolunteersFilteredActivityList(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('yesterday')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        $link = $crawler->selectLink('See in Activities →');

        self::assertCount(1, $link);
        self::assertSame("/admin/activities?volunteer={$volunteer->getId()}", $link->attr('href'));

        // The timeline is read-only; the point of the link is the editable list.
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Activities — Aisha Njoroge');
    }

    #[Test]
    public function showLogsAnActivityWithTheVolunteerAlreadyTicked(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        $link = $crawler->selectLink('Log activity');

        self::assertSame("/admin/activities/new?volunteer={$volunteer->getId()}", $link->attr('href'));

        $crawler = $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSame(
            [(string) $volunteer->getId()],
            $crawler->filter('[data-batch-activity-form-target="checkboxes"] input[type="checkbox"][checked]')->extract(['value']),
        );
    }

    #[Test]
    public function editUpdatesTheVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge', 'phone' => '+254700000000']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $form = $crawler->selectButton('Save')->form([
            'volunteer_form[firstName]' => 'Aisha',
            'volunteer_form[lastName]' => 'Njoroge',
            'volunteer_form[phone][region]' => 'KE',
            'volunteer_form[phone][number]' => '0711 111111',
        ]);
        $client->submit($form);

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('body', '+254 711 111111');
    }

    #[Test]
    public function theStaffFormListsCountriesAlphabeticallyWithNothingPinned(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(3, ['countryOfResidence' => 'DE']);
        $volunteer = VolunteerFactory::createOne(['countryOfResidence' => 'FR']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        // The portal's Kenya-and-Uganda-first order is for applicants only.
        foreach (['nationality', 'countryOfResidence', 'phone][region'] as $field) {
            $first = $crawler->filter(sprintf('select[name="volunteer_form[%s]"] option[value!=""]', $field))->first()->attr('value');
            self::assertSame('AF', $first, $field);
        }
    }

    #[Test]
    public function anUntouchedImportedPhoneThatDoesNotParseSurvivesASave(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'phone' => 'ask Edna']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $client->submit($crawler->selectButton('Save')->form(['volunteer_form[lastName]' => 'Njoroge']));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'ask Edna');
    }

    #[Test]
    public function deleteRemovesAVolunteerWithNoActivities(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/volunteers');
        $client->submitForm('Delete');

        self::assertResponseRedirects('/admin/volunteers');
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'No volunteers yet');
        // A redirect back to the same URL is a Turbo `replace` too: with a
        // flash to show, the page must go back to the top (ADR 0040).
        self::assertSame('reset', $crawler->filter('meta[name="turbo-refresh-scroll"]')->attr('content'));
    }

    /**
     * The index no longer offers Delete once a volunteer has activity, so the
     * way to reach the server guard is the way a reader would in real life:
     * with a page rendered before the activity existed. That stale-tab case is
     * exactly why the guard stays in the controller rather than moving into
     * the view.
     */
    #[Test]
    public function deleteIsBlockedWhenAnActivityReferencesTheVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/volunteers');

        ActivityFactory::createOne(['volunteer' => $volunteer]);
        $client->submitForm('Delete');

        self::assertResponseRedirects('/admin/volunteers');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Cannot delete Aisha Njoroge');
        self::assertSelectorTextContains('body', 'Aisha Njoroge');
    }

    #[Test]
    public function theIndexShowsDeleteAsUnavailableForAVolunteerWithActivity(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        ActivityFactory::createOne(['volunteer' => $volunteer]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers');

        self::assertResponseIsSuccessful();
        // No form to submit, so nothing to confirm and then be refused.
        self::assertCount(0, $crawler->filter('table tbody form'));

        $inert = $crawler->filter('table tbody [aria-disabled="true"]');
        self::assertCount(1, $inert);
        self::assertStringContainsString('Delete', $inert->text());
        // The same sentence the flash would have shown, ahead of the attempt.
        self::assertStringContainsString(
            'Cannot delete Aisha Njoroge — 1 activity references them.',
            (string) $inert->attr('title'),
        );
    }

    #[Test]
    public function theIndexKeepsDeleteForAVolunteerWithNoActivity(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers');

        self::assertCount(1, $crawler->filter('table tbody form'));
        self::assertCount(0, $crawler->filter('table tbody [aria-disabled="true"]'));
    }

    #[Test]
    public function theIndexGuardsOnlyTheRowsWithActivity(): void
    {
        $client = static::createClient();
        foreach (['Aisha Njoroge', 'Grace Wanjiru'] as $fullName) {
            [$firstName, $lastName] = explode(' ', $fullName, 2);
            ActivityFactory::createOne([
                'volunteer' => VolunteerFactory::createOne(['firstName' => $firstName, 'lastName' => $lastName]),
            ]);
        }
        VolunteerFactory::createOne(['firstName' => 'Susan', 'lastName' => 'Njoki']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers');

        self::assertCount(2, $crawler->filter('table tbody [aria-disabled="true"]'));
        self::assertCount(1, $crawler->filter('table tbody form'));
        // The reason in words is on each volunteer's own edit screen, not here.
        self::assertCount(0, $crawler->filter('[data-delete-guard-note]'));
    }

    #[Test]
    public function theEditScreenLinksToAddingAndEditingStays(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $stay = $volunteer->getStays()->first();
        self::assertNotFalse($stay);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers/' . $volunteer->getId() . '/edit');

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('[data-stays] a')->extract(['href']);
        self::assertContains('/admin/volunteers/' . $volunteer->getId() . '/stays/new', $links);
        self::assertContains('/admin/stays/' . $stay->getId() . '/edit', $links);
    }

    /**
     * The form is grouped into the show page's cards, and each card's Edit
     * link on the show page lands on its counterpart.
     */
    #[Test]
    public function theEditFormIsGroupedLikeTheShowPage(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['hobbies' => 'Chess']); // Background is listed only when something is on file.
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        $editLinks = $crawler->filter('a[href*="/edit#"]')->extract(['href']);

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");
        foreach (['glance' => 'phone][number', 'profile' => 'nationality', 'background' => 'hobbies', 'notes' => 'notes'] as $section => $field) {
            self::assertCount(1, $crawler->filter("#{$section} [name=\"volunteer_form[{$field}]\"]"), $section);
            self::assertContains("/admin/volunteers/{$volunteer->getId()}/edit#{$section}", $editLinks);
        }
    }

    #[Test]
    public function theEditScreenSaysWhyDeleteIsUnavailable(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        ActivityFactory::createOne(['volunteer' => $volunteer]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers/' . $volunteer->getId() . '/edit');

        self::assertResponseIsSuccessful();
        $note = $crawler->filter('[data-delete-guard-note]');
        self::assertCount(1, $note);
        // Word for word what the index's inert Delete and the flash both say.
        self::assertStringContainsString(
            'Cannot delete Aisha Njoroge — 1 activity references them.',
            $note->text(),
        );
        // The link sits by the title, not in the note.
        self::assertCount(0, $note->filter('a'));
        $link = $crawler->selectLink('See in Activities →');
        self::assertCount(1, $link);
        self::assertSame(
            '/admin/activities?volunteer=' . $volunteer->getId(),
            $link->attr('href'),
        );
    }

    #[Test]
    public function theEditScreenHasNoNoteForAVolunteerWithNoActivity(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers/' . $volunteer->getId() . '/edit');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-delete-guard-note]'));
    }

    #[Test]
    public function theIndexPaginatesAtTwentyFivePerPage(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(26);

        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/volunteers');
        self::assertCount(25, $crawler->filter('table tbody tr'));

        $crawler = $client->request('GET', '/admin/volunteers?page=2');
        self::assertCount(1, $crawler->filter('table tbody tr'));
    }

    #[Test]
    public function theIndexSortsByARequestedColumn(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);

        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/volunteers?sort=name&direction=asc');
        self::assertStringContainsString('Aisha Achieng', $crawler->filter('table tbody tr')->first()->text());

        $crawler = $client->request('GET', '/admin/volunteers?sort=name&direction=desc');
        self::assertStringContainsString('Zawadi Zuma', $crawler->filter('table tbody tr')->first()->text());
    }

    /**
     * The map is the whitelist, so a stale bookmark or a hand-edited URL falls
     * back to the default order instead of erroring — the same posture
     * ListPaginator already keeps for `page` and `perPage`.
     */
    #[Test]
    public function theIndexShrugsOffAnUnknownSortColumn(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers?sort=v.lastName&direction=sideways');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Aisha Achieng', $crawler->filter('table tbody tr')->first()->text());
    }

    /**
     * The case that would bite: `InputBag::get()` throws a BadRequestException
     * on a non-scalar, so reading `sort` through it would turn `?sort[]=name`
     * into a 400. ListPaginator goes through `query->all()` instead, and the
     * page-size form and page links both skip iterable params.
     */
    #[Test]
    public function theIndexShrugsOffAnArraySortParam(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/volunteers?sort[]=name&direction[]=desc');

        self::assertResponseIsSuccessful();
    }

    /**
     * Covers the shared DataTable header markup, not just this screen: the
     * link text has to stay the bare column label (several tests resolve
     * headers and buttons by text) with the direction carried by aria-sort
     * and an arrow outside the link.
     */
    #[Test]
    public function sortableHeadersLinkOnTheLabelAndAnnounceTheDirection(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers?sort=name&direction=asc');

        self::assertSame('Name', $crawler->filter('[data-sort-link="name"]')->text());
        self::assertSame('ascending', $crawler->filter('thead th')->first()->attr('aria-sort'));

        // A second click flips it; every other column starts over at ascending.
        self::assertStringContainsString('direction=desc', (string) $crawler->filter('[data-sort-link="name"]')->attr('href'));
        self::assertStringContainsString('direction=asc', (string) $crawler->filter('[data-sort-link="email"]')->attr('href'));
    }

    #[Test]
    public function aSortLinkKeepsThePageSizeAndStartsOverAtPageOne(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(26);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers?page=2&perPage=50');

        $href = (string) $crawler->filter('[data-sort-link="email"]')->attr('href');

        self::assertStringContainsString('perPage=50', $href);
        // A new order means a new page 1; keeping the old offset would drop
        // the reader somewhere arbitrary in the re-sorted list.
        self::assertStringNotContainsString('page=2', $href);
    }

    /**
     * Covers the shared components, not just this screen: every control that
     * re-renders the list asks Turbo for a `replace` visit, which the layout's
     * turbo-refresh-scroll meta turns into "stay where the reader is". Without
     * it a sort click at the bottom of a long page lands back at the top.
     * See ADR 0040.
     */
    #[Test]
    public function everyListControlKeepsTheReadersPlace(): void
    {
        $client = static::createClient();
        VolunteerFactory::createMany(26);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/volunteers');

        self::assertSame('preserve', $crawler->filter('meta[name="turbo-refresh-scroll"]')->attr('content'));

        $controls = $crawler->filter('[data-sort-link], [data-pagination] a, [data-pagination-bar] form, form[role="search"]');
        self::assertGreaterThan(4, $controls->count());
        self::assertSame(
            array_fill(0, $controls->count(), 'replace'),
            $controls->each(static fn($control) => $control->attr('data-turbo-action')),
        );
    }

    /**
     * Status has two values, so without the default order kept as a tie-break
     * SQLite is free to hand back a row on page 2 that was already on page 1.
     */
    #[Test]
    public function sortingByALowCardinalityColumnStillPagesWithoutRepeatingRows(): void
    {
        $client = static::createClient();
        foreach (range(1, 26) as $number) {
            VolunteerFactory::createOne(['firstName' => 'Volunteer', 'lastName' => sprintf('Number%02d', $number)]);
        }

        $client->loginUser(UserFactory::createOne());

        $firstPage = $client->request('GET', '/admin/volunteers?sort=status&direction=asc')->filter('table tbody tr')->each(
            static fn($row) => $row->text(),
        );
        $secondPage = $client->request('GET', '/admin/volunteers?sort=status&direction=asc&page=2')->filter('table tbody tr')->each(
            static fn($row) => $row->text(),
        );

        self::assertCount(25, $firstPage);
        self::assertCount(1, $secondPage);
        self::assertSame([], array_intersect($firstPage, $secondPage));
    }

    #[Test]
    public function editSavesSeveralSourcesAndTheProfileListsThem(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $form = $crawler->selectButton('Save')->form();
        $sources = $client->getContainer()->get(SourceRepository::class);
        $wanted = array_map(
            static fn(string $name): string => (string) $sources->findOneBy(['name' => $name])?->getId(),
            ['TikTok', 'Volunteer World'],
        );
        $boxes = $form['volunteer_form[sources]'];
        self::assertIsArray($boxes);
        // Expanded choices are named by position, not by id: tick the box by its value.
        foreach ($boxes as $box) {
            if ($box instanceof ChoiceFormField && in_array($box->availableOptionValues()[0], $wanted, true)) {
                $box->tick();
            }
        }
        $client->submit($form);

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $volunteer = self::reloadVolunteer($client, (int) $volunteer->getId());
        self::assertSame(['TikTok', 'Volunteer World'], $volunteer->getSources()->map(static fn($source): string => $source->getName())->getValues());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        self::assertSelectorTextContains('[data-profile]', 'TikTok, Volunteer World');
    }

    #[Test]
    public function editSavesTheProfileFieldsAndBlanksStoreNull(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $form = $crawler->selectButton('Save')->form([
            'volunteer_form[nationality]' => 'DE',
            'volunteer_form[countryOfResidence]' => 'KE',
            'volunteer_form[dateOfBirth]' => '1998-04-02',
            'volunteer_form[gender]' => 'female',
            'volunteer_form[profession]' => 'Nurse',
            'volunteer_form[interests]' => '',
            'volunteer_form[emergencyContacts]' => 'Anna (sister) +49 170 0000000',
        ]);
        $firstAid = $client->getContainer()->get(SkillRepository::class)->findOneBy(['name' => 'First aid']);
        self::assertNotNull($firstAid);
        $boxes = $form['volunteer_form[skills]'];
        self::assertIsArray($boxes);
        // Expanded choices are named by position, not by id: tick the box by its value.
        foreach ($boxes as $box) {
            if ($box instanceof ChoiceFormField && [(string) $firstAid->getId()] === $box->availableOptionValues()) {
                $box->tick();
            }
        }
        $client->submit($form);

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $volunteer = self::reloadVolunteer($client, (int) $volunteer->getId());
        self::assertSame('DE', $volunteer->getNationality());
        self::assertSame('KE', $volunteer->getCountryOfResidence());
        self::assertSame('1998-04-02', $volunteer->getDateOfBirth()?->format('Y-m-d'));
        self::assertSame('Nurse', $volunteer->getProfession());
        self::assertSame(Gender::Female, $volunteer->getGender());
        self::assertNull($volunteer->getInterests());
        self::assertTrue($volunteer->isProfileIncomplete());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        self::assertSelectorTextContains('[data-profile]', 'Germany');
        self::assertSelectorTextContains('[data-profile]', 'Kenya');
        self::assertSelectorTextContains('[data-profile]', 'Anna (sister)');
        self::assertSelectorTextContains('[data-profile]', 'Female');
        self::assertSelectorTextContains('[data-profile]', 'First aid');
        self::assertCount(1, $crawler->filter('[data-profile-incomplete]'));
    }

    #[Test]
    public function aFutureDateOfBirthIsRefused(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[dateOfBirth]' => new \DateTimeImmutable('+1 day')->format('Y-m-d'),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'A date of birth must be in the past.');
    }

    /**
     * The second slice is situational — a Kenyan volunteer has no pickup
     * airport — so it doesn't count towards the Incomplete profile pill.
     */
    #[Test]
    public function editSavesTheIntroFormAnswersAndTheProfileListsOnlyThoseOnFile(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        self::assertCount(0, $crawler->filter('[data-background]'));

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[instagram]' => '@aisha',
            'volunteer_form[hobbies]' => 'Hiking',
            'volunteer_form[experienceWithChildren]' => '0',
            'volunteer_form[employer]' => '',
        ]));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $volunteer = self::reloadVolunteer($client, (int) $volunteer->getId());
        self::assertSame('@aisha', $volunteer->getInstagram());
        self::assertSame('Hiking', $volunteer->getHobbies());
        self::assertFalse($volunteer->getExperienceWithChildren());
        self::assertNull($volunteer->getEmployer());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        $background = $crawler->filter('[data-background] dt')->each(static fn($dt): string => $dt->text());
        self::assertSame(['Instagram', 'Previous volunteering with children', 'Hobbies'], $background);
        self::assertSame('@aisha', $crawler->filter('[data-background] a[href="https://www.instagram.com/aisha/"]')->text());
    }

    /**
     * One account links to its profile; anything ambiguous stays the text
     * the VM typed, since the edit form keeps it free text.
     *
     * @return iterable<string, array{string, ?string}>
     */
    public static function instagramValues(): iterable
    {
        yield 'bare handle' => ['jane_doe42', 'https://www.instagram.com/jane_doe42/'];
        yield 'profile URL with tracking' => ['https://www.instagram.com/jane.doe?igsh=abc&utm_source=qr', 'https://www.instagram.com/jane.doe/'];
        yield 'two handles' => ['@jane.travels / @jane.cooks', null];
        yield 'a name' => ['Jane Doe', null];
        yield 'an email' => ['jane@example.org', null];
    }

    #[Test]
    #[DataProvider('instagramValues')]
    public function theProfileLinksAnInstagramValueOnlyWhenItNamesOneAccount(string $instagram, ?string $url): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['instagram' => $instagram]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        $links = $crawler->filter('[data-background] a[href*="instagram.com"]');
        if (null === $url) {
            self::assertCount(0, $links);
            self::assertSelectorTextContains('[data-background]', $instagram);
        } else {
            self::assertSame($url, $links->attr('href'));
        }
    }

    #[Test]
    public function editSavesTheSecondSliceFieldsAndBlanksStoreNull(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[accommodationPreference]' => 'Host family',
            'volunteer_form[pickupAirport]' => 'JKIA, Nairobi',
            'volunteer_form[supervisor]' => '',
            'volunteer_form[driveFolderUrl]' => 'https://drive.google.com/drive/folders/abc123',
        ]));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $volunteer = self::reloadVolunteer($client, (int) $volunteer->getId());
        self::assertSame('Host family', $volunteer->getAccommodationPreference());
        self::assertSame('JKIA, Nairobi', $volunteer->getPickupAirport());
        self::assertNull($volunteer->getSupervisor());
        self::assertSame('https://drive.google.com/drive/folders/abc123', $volunteer->getDriveFolderUrl());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        self::assertCount(1, $crawler->filter('[data-drive-folder] a[href="https://drive.google.com/drive/folders/abc123"][rel~="noopener"]'));
        self::assertSelectorTextContains('[data-profile]', 'Host family');
        self::assertSelectorTextContains('[data-profile]', 'JKIA, Nairobi');
    }

    #[Test]
    public function aDriveFolderLinkThatIsNotAUrlIsRefused(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[driveFolderUrl]' => 'not a link',
        ]));

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * The number is stored encrypted — the raw column never holds it — yet
     * the profile and the edit form read it back, and a blank removes it
     * (ADR 0033).
     */
    #[Test]
    public function thePassportNumberIsStoredEncryptedAndReadBack(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $id = (int) $volunteer->getId();
        $crawler = $client->request('GET', "/admin/volunteers/{$id}/edit");

        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[passportNumber]' => 'c01x 00t47',
            'volunteer_form[passportExpiresOn]' => new \DateTimeImmutable('+2 years')->format('Y-m-d'),
        ]));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $stored = self::getContainer()->get('doctrine.dbal.default_connection')
            ->fetchOne('SELECT passport_number_ciphertext FROM volunteer WHERE id = ?', [$id]);
        self::assertIsString($stored);
        self::assertStringNotContainsStringIgnoringCase('C01X00T47', $stored);

        $client->request('GET', "/admin/volunteers/{$id}");
        self::assertSelectorTextContains('[data-passport]', 'C01X00T47');
        self::assertSelectorNotExists('[data-passport-expired]');
        self::assertSelectorNotExists('[data-passport-expiring]');

        $crawler = $client->request('GET', "/admin/volunteers/{$id}/edit");
        self::assertInputValueSame('volunteer_form[passportNumber]', 'C01X00T47');

        $client->submit($crawler->selectButton('Save')->form(['volunteer_form[passportNumber]' => '']));
        self::assertNull(self::reloadVolunteer($client, $id)->getPassportNumberCiphertext());
    }

    #[Test]
    public function aPassportNumberWithPunctuationIsRefused(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");

        $client->submit($crawler->selectButton('Save')->form([
            'volunteer_form[passportNumber]' => 'C01-X00',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'A passport number has letters and digits only.');
    }

    #[Test]
    public function theProfileFlagsAnExpiredOrSoonExpiringPassport(): void
    {
        $client = static::createClient();
        $expired = VolunteerFactory::createOne(['passportExpiresOn' => new \DateTimeImmutable('-1 day midnight')]);
        $soon = VolunteerFactory::createOne(['passportExpiresOn' => new \DateTimeImmutable('+3 months midnight')]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$expired->getId()}");
        self::assertSelectorExists('[data-passport-expired]');
        self::assertSelectorTextContains('[data-passport]', 'Number not on file');

        $client->request('GET', "/admin/volunteers/{$soon->getId()}");
        self::assertSelectorExists('[data-passport-expiring]');
    }

    /** A spreadsheet leaves the app's access control once downloaded (ADR 0029, ADR 0033). */
    #[Test]
    public function theExportCarriesNoSecondSliceOrPassportData(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Aisha', 'supervisor' => 'Kingsley']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form(['volunteer_form[passportNumber]' => 'C01X00T47']));

        $client->request('GET', '/admin/volunteers/export.csv');
        $body = $client->getInternalResponse()->getContent();
        self::assertStringContainsString('Aisha', $body);
        self::assertStringNotContainsString('C01X00T47', $body);
        self::assertStringNotContainsString('Kingsley', $body);
    }

    /**
     * A landscape JPEG tagged "rotate 90° clockwise" with a GPS tag, as a phone
     * would send it: stored upright, at most 800 px, with no metadata left.
     */
    #[Test]
    public function anUploadedPhotoIsTurnedUprightShrunkAndStrippedOfMetadata(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $upload = self::jpegWithExif(1200, 600);
        self::assertSame('S', exif_read_data($upload)['GPSLatitudeRef'] ?? null, 'The fixture must carry GPS.');

        self::submitPhoto($client, (int) $volunteer->getId(), $upload);

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/photo");
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));

        $stored = (string) $client->getResponse()->getContent();
        $size = getimagesizefromstring($stored);
        self::assertIsArray($size);
        self::assertSame([400, 800], [$size[0], $size[1]]);
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($stored));
        self::assertArrayNotHasKey('GPSLatitudeRef', is_array($exif) ? $exif : []);
        self::assertArrayNotHasKey('Orientation', is_array($exif) ? $exif : []);
    }

    #[Test]
    public function aFileThatIsNotAPictureIsRefused(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $path = (string) tempnam(sys_get_temp_dir(), 'not-a-photo');
        file_put_contents($path, 'plain text, not a picture');

        self::submitPhoto($client, (int) $volunteer->getId(), $path);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Upload a JPEG, PNG or WebP picture.');
        self::assertSame(0, self::photoRows());
    }

    #[Test]
    public function removePhotoDeletesTheStoredPicture(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withPhoto()->create();
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/edit");
        self::assertCount(1, $crawler->filter('img[alt^="Current photo"]'));

        $form = $crawler->selectButton('Save')->form();
        $checkbox = $form['volunteer_form[removePhoto]'];
        self::assertInstanceOf(ChoiceFormField::class, $checkbox);
        $checkbox->tick();
        $client->submit($form);

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        self::assertSame(0, self::photoRows());
        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/photo");
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function deletingAVolunteerDeletesTheirPhoto(): void
    {
        $client = static::createClient();
        VolunteerFactory::new()->withPhoto()->create();
        self::assertSame(1, self::photoRows());
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/volunteers');
        $client->submitForm('Delete');

        self::assertResponseRedirects('/admin/volunteers');
        self::assertSame(0, self::photoRows());
    }

    #[Test]
    public function theProfileShowsThePhotoOrItsPlaceholder(): void
    {
        $client = static::createClient();
        $with = VolunteerFactory::new()->withPhoto()->create();
        $without = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$with->getId()}");
        self::assertCount(1, $crawler->filter('[data-volunteer-photo]'));

        $crawler = $client->request('GET', "/admin/volunteers/{$without->getId()}");
        self::assertCount(0, $crawler->filter('[data-volunteer-photo]'));
        self::assertSelectorTextContains('a[title="Add a photo"]', 'AN');
    }

    /**
     * ADR 0026: the stay covering today wins; without one, the latest stay.
     */
    #[Test]
    public function theProfileShowsTheBranchOfAttachment(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $current = VolunteerFactory::createOne();
        StayFactory::new()->past()->create(['volunteer' => $current, 'branch' => $mombasa]);
        $former = VolunteerFactory::new()->withoutStay()->create();
        StayFactory::new()->past()->create(['volunteer' => $former]);
        StayFactory::createOne([
            'volunteer' => $former,
            'branch' => $mombasa,
            'startDate' => $today->modify('-3 months'),
            'endDate' => $today->modify('-2 months'),
        ]);
        $newcomer = VolunteerFactory::new()->withoutStay()->create();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$current->getId()}");
        self::assertSelectorTextSame('[data-branch-of-attachment]', 'Nairobi (HQ)');
        $client->request('GET', "/admin/volunteers/{$former->getId()}");
        self::assertSelectorTextSame('[data-branch-of-attachment]', 'Mombasa');
        $client->request('GET', "/admin/volunteers/{$newcomer->getId()}");
        self::assertSelectorTextSame('[data-branch-of-attachment]', '—');
    }

    /**
     * The record is often entered weeks after the work started, so the date
     * comes from the oldest activity, not from createdAt.
     */
    #[Test]
    public function volunteerSinceIsTheOldestActivityDate(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $veteran = VolunteerFactory::createOne();
        ActivityFactory::createOne(['volunteer' => $veteran, 'date' => $today->modify('-20 days')]);
        ActivityFactory::createOne(['volunteer' => $veteran, 'date' => $today->modify('-3 days')]);
        $planned = VolunteerFactory::createOne();
        ActivityFactory::createOne(['volunteer' => $planned, 'date' => $today->modify('+5 days')]);
        $newcomer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$veteran->getId()}");
        self::assertSelectorTextSame('[data-volunteer-since]', 'Volunteer since ' . $today->modify('-20 days')->format('j F Y'));
        $client->request('GET', "/admin/volunteers/{$planned->getId()}");
        self::assertSelectorTextSame('[data-volunteer-since]', 'First activity planned for ' . $today->modify('+5 days')->format('j F Y'));
        $client->request('GET', "/admin/volunteers/{$newcomer->getId()}");
        self::assertSelectorTextSame('[data-volunteer-since]', 'Added on ' . $newcomer->getCreatedAt()->format('j F Y'));
    }

    #[Test]
    public function theListShowsAThumbnailOrAPlaceholderWithoutLoadingPhotoBytes(): void
    {
        $client = static::createClient();
        $with = VolunteerFactory::new()->withPhoto()->create(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);
        $client->loginUser(UserFactory::createOne());
        $photoId = $with->getPhoto()?->getId();
        // Foundry built the photo in this same manager; forget it, so the list
        // loads volunteers from the database as it does in production.
        $client->getContainer()->get('doctrine')->getManager()->clear();

        $crawler = $client->request('GET', '/admin/volunteers?sort=name&direction=asc');

        $rows = $crawler->filter('table tbody tr');
        self::assertSame(
            "/admin/volunteers/{$with->getId()}/photo?v={$photoId}&size=thumb",
            $rows->eq(0)->filter('img[data-avatar]')->attr('src'),
        );
        self::assertCount(1, $rows->eq(1)->filter('[data-avatar-placeholder]'));
        // The avatar adds no text, so the cell still reads as the bare name.
        self::assertSame('Aisha Achieng', trim($rows->eq(0)->filter('td')->first()->text()));

        $manager = $client->getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        $listed = $manager->find(Volunteer::class, (int) $with->getId());
        self::assertNotNull($listed?->getPhoto());
        self::assertTrue($manager->getUnitOfWork()->isUninitializedObject($listed->getPhoto()), 'The list must not load photo bytes.');
    }

    #[Test]
    public function theThumbnailIsSmallAndCachedWhileItsUrlIsCurrent(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        self::submitPhoto($client, (int) $volunteer->getId(), self::jpegWithExif(1200, 600));
        $photoId = self::reloadVolunteer($client, (int) $volunteer->getId())->getPhoto()?->getId();

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/photo?v={$photoId}&size=thumb");
        self::assertResponseIsSuccessful();
        $size = getimagesizefromstring((string) $client->getResponse()->getContent());
        self::assertIsArray($size);
        self::assertSame([48, 96], [$size[0], $size[1]]);
        self::assertStringContainsString('immutable', (string) $client->getResponse()->headers->get('Cache-Control'));

        // A stale or missing v must not be cached for a year.
        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/photo?v=stale");
        self::assertStringNotContainsString('immutable', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    private static function submitPhoto(KernelBrowser $client, int $volunteerId, string $path): void
    {
        $form = $client->request('GET', "/admin/volunteers/{$volunteerId}/edit")->selectButton('Save')->form();
        $field = $form['volunteer_form[photo]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
        $client->submit($form);
    }

    /** Through a cleared manager: the identity map still holds the pre-submission object. */
    private static function reloadVolunteer(KernelBrowser $client, int $id): Volunteer
    {
        $manager = $client->getContainer()->get('doctrine')->getManager();
        $manager->clear();
        $volunteer = $manager->getRepository(Volunteer::class)->find($id);
        self::assertInstanceOf(Volunteer::class, $volunteer);

        return $volunteer;
    }

    private static function photoRows(): int
    {
        $count = self::getContainer()->get('doctrine.dbal.default_connection')->fetchOne('SELECT COUNT(*) FROM volunteer_photo');

        return is_numeric($count) ? (int) $count : -1;
    }

    /**
     * A GD-drawn JPEG with a hand-built EXIF segment: Orientation 6 (rotate
     * 90° clockwise) and a GPS IFD holding GPSLatitudeRef "S". GD can't write
     * EXIF, and a committed phone photo would be a real person's.
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function jpegWithExif(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $entry = static fn(int $tag, int $type, int $value): string => pack('vvVV', $tag, $type, 1, $value);
        $tiff = "II\x2A\x00" . pack('V', 8)
            . pack('v', 2) . pack('vvVv', 0x0112, 3, 1, 6) . "\x00\x00" . $entry(0x8825, 4, 38) . pack('V', 0)
            . pack('v', 1) . pack('vvV', 0x0001, 2, 2) . "S\x00\x00\x00" . pack('V', 0);
        $segment = "Exif\x00\x00" . $tiff;
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($segment) + 2) . $segment . substr($jpeg, 2);

        $path = (string) tempnam(sys_get_temp_dir(), 'photo') . '.jpg';
        file_put_contents($path, $jpeg);

        return $path;
    }

    /**
     * Portal sign-ups on the staff side (ADR 0052): a pill on the list, a
     * filter that reaches the export, a nav count that clears once someone
     * opens the record, and the login removed with the volunteer.
     */
    #[Test]
    public function onlineSignUpsAreBadgedFilteredAndCountedUntilOpened(): void
    {
        $client = static::createClient();
        $account = VolunteerAccountFactory::createOne(['volunteer' => VolunteerFactory::new()->withoutStay()->with(['firstName' => 'Amani'])]);
        VolunteerFactory::createOne(['firstName' => 'Baraka']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/volunteers');
        self::assertSelectorTextContains('[data-new-signups]', '1 new sign-up');
        self::assertStringContainsString('Online', $crawler->filter('tr:contains("Amani")')->text());
        self::assertStringNotContainsString('Online', $crawler->filter('tr:contains("Baraka")')->text());

        $client->request('GET', '/admin/volunteers?signup=new');
        self::assertSelectorTextContains('table', 'Amani');
        self::assertSelectorTextNotContains('table', 'Baraka');

        $client->request('GET', '/admin/volunteers/export.csv?signup=online');
        $csv = $client->getInternalResponse()->getContent();
        self::assertStringContainsString('Amani', $csv);
        self::assertStringNotContainsString('Baraka', $csv);

        $client->request('GET', "/admin/volunteers/{$account->getVolunteer()->getId()}");
        self::assertSelectorTextContains('[data-volunteer-portal]', 'Signed up online on');
        self::assertSelectorTextContains('[data-volunteer-portal]', 'no sensitive-data consent');

        $client->request('GET', '/admin/volunteers');
        self::assertSelectorNotExists('[data-new-signups]');
        $client->request('GET', '/admin/volunteers?signup=new');
        self::assertSelectorTextNotContains('table', 'Amani');
    }

    #[Test]
    public function aMalformedSignUpFilterIsABadRequest(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/volunteers?signup=everyone');

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function deletingAVolunteerDeletesTheirPortalLogin(): void
    {
        $client = static::createClient();
        VolunteerAccountFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/volunteers');
        $client->submitForm('Delete');

        self::assertResponseRedirects('/admin/volunteers');
        self::assertSame(0, VolunteerAccountFactory::repository()->count([]));
    }
}
