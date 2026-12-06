<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\AchievementFactory;
use App\Factory\BranchFactory;
use App\Factory\IndicatorFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class AchievementControllerTest extends WebTestCase
{
    use ReadsListExports;

    #[Test]
    public function anAchievementAddedFromAStayShowsOnItsStayPage(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Nadia']);
        $stay = StayFactory::createOne([
            'volunteer' => $volunteer,
            'startDate' => new \DateTimeImmutable('2026-09-01'),
            'endDate' => new \DateTimeImmutable('2026-09-30'),
        ]);
        $project = ProjectFactory::createOne(['name' => 'Kibera Library']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[title]' => 'Building a library',
            'achievement_form[achievedOn]' => '2026-09-15',
            'achievement_form[project]' => (string) $project->getId(),
        ]));

        self::assertResponseRedirects("/admin/stays/{$stay->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-achievements]', 'Building a library');
        self::assertSelectorTextContains('[data-achievements]', '15 Sep 2026 · Kibera Library');
        AchievementFactory::assert()->count(1);
    }

    #[Test]
    public function anAchievementMustFallWithinItsStay(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne([
            'startDate' => new \DateTimeImmutable('2026-09-01'),
            'endDate' => new \DateTimeImmutable('2026-09-30'),
        ]);
        $project = ProjectFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[title]' => 'Building a library',
            'achievement_form[achievedOn]' => '2026-10-01',
            'achievement_form[project]' => (string) $project->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Choose a day within the stay, 1 Sep 2026 – 30 Sep 2026.');
        AchievementFactory::assert()->count(0);
    }

    #[Test]
    public function anAchievementsProjectMustBeAtTheStaysBranch(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne();
        $project = ProjectFactory::createOne(['branch' => BranchFactory::find(['name' => 'Mombasa'])]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[title]' => 'Building a library',
            'achievement_form[achievedOn]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'achievement_form[project]' => (string) $project->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This project is at Mombasa, but the stay is at Nairobi (HQ).');
    }

    #[Test]
    public function anAchievementNeedsATitle(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne();
        $project = ProjectFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[achievedOn]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'achievement_form[project]' => (string) $project->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Say what was achieved.');
    }

    #[Test]
    public function anAchievementCanCountSomething(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne();
        $project = ProjectFactory::createOne(['name' => 'Kibera Library']);
        $children = IndicatorFactory::createOne(['name' => 'Children reached']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[title]' => 'Reading club',
            'achievement_form[achievedOn]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'achievement_form[project]' => (string) $project->getId(),
            'achievement_form[quantity]' => '1200',
            'achievement_form[indicator]' => (string) $children->getId(),
        ]));

        self::assertResponseRedirects("/admin/stays/{$stay->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-achievements]', 'Kibera Library · 1,200 Children reached');
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function halfAPair(): iterable
    {
        yield 'a number without what it counts' => ['12', null, 'Choose what this number counts.'];
        yield 'what it counts without a number' => ['', 'indicator', 'Enter how many.'];
        yield 'zero' => ['0', 'indicator', 'This value should be positive.'];
    }

    #[Test]
    #[DataProvider('halfAPair')]
    public function theIndicatorAndQuantityComeAsAPair(string $quantity, ?string $indicator, string $error): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne();
        $project = ProjectFactory::createOne();
        $children = IndicatorFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/achievements/new");
        $client->submit($crawler->selectButton('Save')->form([
            'achievement_form[title]' => 'Reading club',
            'achievement_form[achievedOn]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'achievement_form[project]' => (string) $project->getId(),
            'achievement_form[quantity]' => $quantity,
            'achievement_form[indicator]' => null === $indicator ? '' : (string) $children->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', $error);
        AchievementFactory::assert()->count(0);
    }

    #[Test]
    public function editingAnAchievementUpdatesIt(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne(['title' => 'Building a library']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/achievements/{$achievement->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form(['achievement_form[title]' => 'Opening a library']));

        self::assertResponseRedirects("/admin/stays/{$achievement->getStay()?->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-achievements]', 'Opening a library');
    }

    #[Test]
    public function deleteRemovesAnAchievement(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$achievement->getStay()?->getVolunteer()?->getId()}");
        $client->submit($crawler->filter('[data-achievements]')->selectButton('Delete')->form());

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Achievement was deleted.');
        AchievementFactory::assert()->count(0);
    }

    #[Test]
    public function deleteIsRefusedWithoutAValidToken(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', "/admin/achievements/{$achievement->getId()}/delete", ['_token' => 'forged']);

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid security token');
        AchievementFactory::assert()->count(1);
    }

    #[Test]
    public function deletingTheStayDeletesItsAchievements(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne();
        $volunteer = $achievement->getStay()?->getVolunteer();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer?->getId()}");
        $client->submit($crawler->filter('[data-stays]')->selectButton('Delete')->form());

        StayFactory::assert()->count(0);
        AchievementFactory::assert()->count(0);
    }

    #[Test]
    public function theVolunteerPageListsAchievementsNewestFirst(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne([
            'startDate' => new \DateTimeImmutable('2026-01-01'),
            'endDate' => new \DateTimeImmutable('2026-12-31'),
        ]);
        AchievementFactory::createOne(['stay' => $stay, 'title' => 'Older', 'achievedOn' => new \DateTimeImmutable('2026-03-01')]);
        AchievementFactory::createOne(['stay' => $stay, 'title' => 'Newer', 'achievedOn' => new \DateTimeImmutable('2026-06-01')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$stay->getVolunteer()?->getId()}");

        self::assertStringContainsString('Newer', $crawler->filter('[data-achievements] li')->first()->text());
    }

    #[Test]
    public function theIndexListsAchievementsAndExportsThemWithoutTheDescription(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Nadia', 'lastName' => 'Otieno']);
        $achievement = AchievementFactory::createOne([
            'stay' => StayFactory::new(['volunteer' => $volunteer]),
            'project' => ProjectFactory::new(['name' => 'Kibera Library']),
            'title' => 'Building a library',
            'description' => 'Private detail',
            'achievedOn' => $today = new \DateTimeImmutable('today'),
        ]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/reports/achievements');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'A volunteer appears here only once an achievement has been added to one of their stays.');
        self::assertSelectorTextContains('table tbody', 'Building a library');
        self::assertSelectorExists("table tbody a[href=\"/admin/stays/{$achievement->getStay()?->getId()}\"]");

        self::assertSame(
            [[$today->format('j M Y'), 'Building a library', 'Nadia Otieno', 'Kibera Library', 'Nairobi (HQ)', '—', '—']],
            self::exportedRows($client, '/admin/reports/achievements/export.csv'),
        );
    }

    #[Test]
    public function theIndexChartsWhatAchievementsCountedPerIndicator(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $children = IndicatorFactory::createOne(['name' => 'Children reached']);
        AchievementFactory::createMany(2, [
            'stay' => StayFactory::new(['startDate' => $today, 'endDate' => $today]),
            'achievedOn' => $today,
            'indicator' => $children,
            'quantity' => 600,
        ]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/reports/achievements');

        self::assertResponseIsSuccessful();
        $chart = $crawler->filter('[data-impact] figure');
        self::assertCount(1, $chart);
        self::assertStringContainsString('Children reached', $chart->filter('figcaption')->text());
        self::assertStringContainsString('1,200 in 12 months · peak 1,200 in ' . $today->format('M'), $chart->filter('figcaption')->text());
        self::assertSame(
            [$today->format('F Y'), '1,200'],
            $chart->filter('table tbody tr')->last()->filter('th, td')->each(static fn($cell) => $cell->text()),
        );
    }

    #[Test]
    public function theAchievementFormAndTheIndexLinkToTheIndicators(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne();
        $stayId = $achievement->getStay()?->getId();
        $client->loginUser(UserFactory::createOne());

        // The form: a "⚙ Manage" link on the Project and Indicator label
        // lines, in a new tab so the typed form survives, beside the <label>
        // rather than inside it.
        foreach (["/admin/stays/{$stayId}/achievements/new", "/admin/achievements/{$achievement->getId()}/edit"] as $path) {
            $crawler = $client->request('GET', $path);

            self::assertResponseIsSuccessful();
            foreach (['/admin/projects' => 'achievement_form_project', '/admin/indicators' => 'achievement_form_indicator'] as $href => $fieldId) {
                $link = $crawler->filter(\sprintf('[data-controller~="manage-link"][data-manage-link-field-value="%s"] a[data-manage-link][href="%s"]', $fieldId, $href));
                self::assertCount(1, $link, "{$path} {$href}");
                self::assertSame('_blank', $link->attr('target'));
                self::assertSame('noopener', $link->attr('rel'));
            }
            self::assertSelectorTextContains('a[data-manage-link][href="/admin/indicators"] .sr-only', 'indicators (opens in a new tab)');
            self::assertCount(0, $crawler->filter('label a[data-manage-link]'), $path);
            self::assertCount(2, $crawler->filter('a[data-manage-link]'), $path);
        }

        $crawler = $client->request('GET', '/admin/reports/achievements');
        self::assertResponseIsSuccessful();
        // The same ManageLink as on the forms (gear, grey, "Manage"), but in
        // the same tab: a report has nothing typed to lose.
        $link = $crawler->filter('a[data-indicators-link][href="/admin/indicators"]');
        self::assertCount(1, $link);
        self::assertCount(1, $link->filter('svg[aria-hidden="true"]'));
        self::assertStringContainsString('text-slate-500', (string) $link->attr('class'));
        $hidden = $link->filter('.sr-only')->text(null, false);
        self::assertSame("\u{a0}indicators", $hidden);
        self::assertSame('Manage', trim(str_replace($hidden, '', $link->text(null, false))));
        self::assertNull($link->attr('target'));
    }

    #[Test]
    public function theIndexSaysHowToGetAChartWhenNothingIsCounted(): void
    {
        $client = static::createClient();
        AchievementFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/reports/achievements');

        self::assertSelectorNotExists('[data-impact] figure');
        self::assertSelectorTextContains('[data-impact]', 'Nothing counted in the last 12 months.');
    }

    #[Test]
    public function theIndexSaysHowManyAchievementsAndVolunteers(): void
    {
        $client = static::createClient();
        AchievementFactory::createMany(2, ['stay' => StayFactory::createOne()]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/reports/achievements');

        self::assertSelectorTextContains('[data-achievement-totals]', '2 achievements by 1 volunteer.');
    }

    #[Test]
    public function theIndexExplainsHowToAddAnAchievement(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/reports/achievements');

        self::assertSelectorTextContains('[data-achievement-explainer] summary', 'How to add an achievement');
        self::assertSelectorTextContains('[data-achievement-explainer]', 'click + Achievement on the stay it happened in');
    }

    #[Test]
    public function theIndexListsVolunteersHereNowWithNoAchievementYet(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        AchievementFactory::createOne([
            'stay' => StayFactory::new(['volunteer' => VolunteerFactory::new()->withoutStay()->with(['firstName' => 'Recorded'])]),
        ]);
        $waiting = StayFactory::createOne(['volunteer' => VolunteerFactory::new()->withoutStay()->with(['firstName' => 'Waiting'])]);
        StayFactory::createOne([
            'volunteer' => VolunteerFactory::new()->withoutStay()->with(['firstName' => 'Gone']),
            'startDate' => $today->modify('-3 months'),
            'endDate' => $today->modify('-2 months'),
        ]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/reports/achievements');

        $list = $crawler->filter('[data-stays-without]');
        self::assertStringContainsString('Waiting', $list->text());
        self::assertStringNotContainsString('Recorded', $list->text());
        self::assertStringNotContainsString('Gone', $list->text());
        self::assertCount(1, $list->filter('li'));
        self::assertCount(1, $list->filter("a[href=\"/admin/stays/{$waiting->getId()}/achievements/new\"]"));
    }

    #[Test]
    public function theIndexSaysWhenEveryoneHereNowHasAnAchievement(): void
    {
        $client = static::createClient();
        AchievementFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/reports/achievements');

        self::assertSelectorTextContains('[data-stays-without]', 'Every volunteer here now has at least one achievement in their stay.');
    }
}
