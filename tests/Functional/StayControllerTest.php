<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\AchievementFactory;
use App\Factory\ActivityFactory;
use App\Factory\ActivityTypeFactory;
use App\Factory\BranchFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use App\Entity\Stay;
use App\Enum\ActivityDuration;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class StayControllerTest extends WebTestCase
{
    #[Test]
    public function aStayAddedFromTheVolunteerPageShowsThereWithItsBranch(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Aisha', 'lastName' => 'Njoroge']);
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/stays/new");
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) $mombasa->getId(),
            'stay_form[startDate]' => '2026-09-01',
            'stay_form[endDate]' => '2026-09-30',
        ]));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-stays]', 'Mombasa');
        self::assertSelectorTextContains('[data-stays]', '1 Sep 2026 – 30 Sep 2026');
        StayFactory::assert()->count(1);
    }

    #[Test]
    public function aStayCannotEndBeforeItStarts(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/stays/new");
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) BranchFactory::find(['name' => 'Mombasa'])->getId(),
            'stay_form[startDate]' => '2026-09-30',
            'stay_form[endDate]' => '2026-09-01',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'A stay cannot end before it starts.');
        StayFactory::assert()->count(0);
    }

    #[Test]
    public function aStayCannotOverlapAnotherStayOfTheSameVolunteer(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        StayFactory::createOne([
            'volunteer' => $volunteer,
            'branch' => BranchFactory::find(['name' => 'Nairobi (HQ)']),
            'startDate' => new \DateTimeImmutable('2026-09-01'),
            'endDate' => new \DateTimeImmutable('2026-09-30'),
        ]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}/stays/new");
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) BranchFactory::find(['name' => 'Mombasa'])->getId(),
            'stay_form[startDate]' => '2026-09-30',
            'stay_form[endDate]' => '2026-10-15',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'This overlaps the stay at Nairobi (HQ), 1 Sep 2026 – 30 Sep 2026.');
        StayFactory::assert()->count(1);
    }

    #[Test]
    public function aStayCannotBeShrunkAwayFromItsActivities(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $stay = StayFactory::createOne([
            'volunteer' => $volunteer,
            'startDate' => new \DateTimeImmutable('2026-09-01'),
            'endDate' => new \DateTimeImmutable('2026-09-30'),
        ]);
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('2026-09-25')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form(['stay_form[endDate]' => '2026-09-20']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', '1 activity logged in this stay would fall outside these dates.');
    }

    #[Test]
    public function editingAStayMovesItToAnotherBranch(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $stay = StayFactory::createOne(['volunteer' => $volunteer, 'branch' => BranchFactory::find(['name' => 'Nairobi (HQ)'])]);
        $samburu = BranchFactory::find(['name' => 'Samburu']);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form(['stay_form[branch]' => (string) $samburu->getId()]));

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('[data-stays]', 'Samburu');
    }

    #[Test]
    public function deleteRemovesAStayWithNoActivity(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        StayFactory::createOne(['volunteer' => $volunteer]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        $client->submitForm('Delete');

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Stay was deleted.');
        StayFactory::assert()->count(0);
    }

    #[Test]
    public function theVolunteerPageShowsDeleteAsUnavailableForAStayWithActivity(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        self::assertCount(0, $crawler->filter('[data-stays] form'));
        self::assertSelectorTextContains('[data-stays] [aria-disabled="true"]', 'Cannot delete this stay — 1 activity is logged in it.');
    }

    /** A page rendered before the activity existed still reaches the server-side guard. */
    #[Test]
    public function deleteIsRefusedWhileActivitiesAreLoggedInTheStay(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");

        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('today')]);
        $client->submitForm('Delete');

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Cannot delete this stay');
        StayFactory::assert()->count(1);
    }

    #[Test]
    public function aStayCannotBeMovedAwayFromItsActivitiesProjects(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $stay = StayFactory::createOne(['volunteer' => $volunteer, 'branch' => BranchFactory::find(['name' => 'Nairobi (HQ)'])]);
        // ProjectFactory defaults to Nairobi (HQ) too.
        ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) BranchFactory::find(['name' => 'Samburu'])->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "1 activity logged in this stay is at another branch's projects.");
    }

    #[Test]
    public function aStayCannotBeShrunkAwayFromItsAchievements(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne([
            'startDate' => new \DateTimeImmutable('2026-09-01'),
            'endDate' => new \DateTimeImmutable('2026-09-30'),
        ]);
        AchievementFactory::createOne(['stay' => $stay, 'achievedOn' => new \DateTimeImmutable('2026-09-25')]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form(['stay_form[endDate]' => '2026-09-20']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', '1 achievement in this stay would fall outside these dates.');
    }

    #[Test]
    public function aStayCannotBeMovedAwayFromItsAchievementsProjects(): void
    {
        $client = static::createClient();
        // StayFactory and ProjectFactory both default to Nairobi (HQ).
        $achievement = AchievementFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$achievement->getStay()?->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form([
            'stay_form[branch]' => (string) BranchFactory::find(['name' => 'Samburu'])->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "1 achievement in this stay is at another branch's projects.");
    }

    #[Test]
    public function viewOpensTheStayPageWithItsAchievementsWhichTheEditPageListsToo(): void
    {
        $client = static::createClient();
        $achievement = AchievementFactory::createOne(['title' => 'Building a library']);
        $stay = $achievement->getStay();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/volunteers/{$stay?->getVolunteer()?->getId()}");
        $client->click($crawler->filter('[data-stays]')->selectLink('View')->link());

        self::assertRouteSame('stay_show');
        self::assertSelectorTextContains('[data-achievements]', 'Building a library');

        $client->request('GET', "/admin/stays/{$stay?->getId()}/edit");
        self::assertSelectorTextContains('[data-achievements]', 'Building a library');
    }

    #[Test]
    public function theStayPageCountsOnlyTheStaysOwnActivities(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $stay = StayFactory::createOne(['volunteer' => $volunteer, 'startDate' => $today->modify('-10 days'), 'endDate' => $today->modify('+10 days')]);
        StayFactory::createOne(['volunteer' => $volunteer, 'startDate' => $today->modify('-6 months'), 'endDate' => $today->modify('-5 months')]);
        $project = ProjectFactory::createOne(['name' => 'Olympic School']);
        $reading = ProgramFactory::createOne(['name' => 'Reading', 'project' => $project]);
        $maths = ProgramFactory::createOne(['name' => 'Maths', 'project' => $project]);
        $teaching = ActivityTypeFactory::createOne(['name' => 'Teaching']);
        foreach ([
            ['program' => $reading, 'date' => $today->modify('-2 days'), 'duration' => ActivityDuration::FullDay],
            ['program' => $reading, 'date' => $today->modify('-1 day'), 'duration' => ActivityDuration::HalfDay],
            ['program' => $maths, 'date' => $today->modify('-1 day'), 'duration' => ActivityDuration::FullDay],
            ['program' => $maths, 'date' => $today->modify('+3 days'), 'duration' => ActivityDuration::FullDay],
            ['program' => $maths, 'date' => $today->modify('-160 days'), 'duration' => ActivityDuration::FullDay, 'notes' => 'In the other stay'],
        ] as $attributes) {
            ActivityFactory::createOne(['volunteer' => $volunteer, 'activityType' => $teaching] + $attributes);
        }
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-kpi-tiles] > div:nth-child(1)', '4');
        self::assertSelectorTextContains('[data-kpi-tiles] > div:nth-child(1)', 'incl. 1 planned');
        // Dates -2, -1 and the planned +3, of the 21-day stay.
        self::assertSelectorTextContains('[data-kpi-tiles] > div:nth-child(2)', '3');
        self::assertSelectorTextContains('[data-kpi-tiles] > div:nth-child(2)', 'of 21 days in the stay');
        self::assertSelectorTextNotContains('body', 'In the other stay');
        // The planned Maths day counts, so a stay shows its expected outcome.
        self::assertSame(['2', '2'], $crawler->filter('[data-impact-program] [data-impact-count]')->each(static fn($cell) => trim($cell->text())));
        // Every activity is a day whatever its duration: Reading's full day and
        // half day are 2 of the 4 days, not 1.5 of 3.5.
        $pie = $crawler->filter('[data-dispatch] figure')->first();
        self::assertStringContainsString('4 days · incl. 1 planned', $pie->text());
        self::assertStringContainsString('Olympic School — Reading 2 50%', $pie->text());
    }

    /**
     * A stay the volunteer declared on the portal stays "Self-declared" until
     * a staff member saves it (ADR 0052).
     */
    #[Test]
    public function aStaffSaveConfirmsASelfDeclaredStay(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::new()->withoutStay()->create();
        $stay = Stay::declaredByVolunteer()
            ->setBranch(BranchFactory::find(['name' => 'Nairobi (HQ)']))
            ->setStartDate(new \DateTimeImmutable('2027-02-01'))
            ->setEndDate(new \DateTimeImmutable('2027-03-01'))
            ->setVolunteer($volunteer);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist($stay);
        $entityManager->flush();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$volunteer->getId()}");
        self::assertSelectorTextContains('[data-stays]', 'Self-declared');

        $crawler = $client->request('GET', "/admin/stays/{$stay->getId()}/edit");
        $client->submit($crawler->selectButton('Save')->form());

        self::assertResponseRedirects("/admin/volunteers/{$volunteer->getId()}");
        $client->followRedirect();
        self::assertSelectorTextNotContains('[data-stays]', 'Self-declared');
        $reloaded = static::getContainer()->get(EntityManagerInterface::class)->find(Stay::class, $stay->getId());
        self::assertInstanceOf(Stay::class, $reloaded);
        self::assertNotNull($reloaded->getConfirmedAt());
    }

    #[Test]
    public function aStayEnteredByStaffIsConfirmedFromTheStart(): void
    {
        $client = static::createClient();
        $stay = StayFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/admin/volunteers/{$stay->getVolunteer()?->getId()}");

        self::assertFalse($stay->isSelfDeclared());
        self::assertSelectorTextNotContains('[data-stays]', 'Self-declared');
    }
}
