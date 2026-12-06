<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Activity;
use App\Factory\ActivityFactory;
use App\Factory\ActivityTypeFactory;
use App\Factory\BranchFactory;
use App\Factory\EscortFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class ActivityControllerTest extends WebTestCase
{
    use ReadsListExports;

    /**
     * Current view keeps the volunteer filter; whole list drops it (ADR 0029).
     */
    #[Test]
    public function theExportKeepsTheVolunteerFilterOrExportsEveryRow(): void
    {
        $client = static::createClient();
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        ActivityFactory::createMany(2, ['volunteer' => $aisha]);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma'])]);
        $client->loginUser(UserFactory::createOne());

        $filtered = self::exportedRows($client, '/admin/activities/export.csv?volunteer=' . $aisha->getId() . '&page=2');
        self::assertSame(['Aisha Achieng', 'Aisha Achieng'], array_column($filtered, 1));

        self::assertCount(3, self::exportedRows($client, '/admin/activities/export.csv'));
    }

    /**
     * ADR 0023: a malformed parameter on the export URL degrades to the
     * default, exactly as it does on the list.
     */
    #[Test]
    public function theExportShrugsOffMalformedParameters(): void
    {
        $client = static::createClient();
        ActivityFactory::createMany(3);
        $client->loginUser(UserFactory::createOne());

        $rows = self::exportedRows($client, '/admin/activities/export.csv?volunteer[]=1&sort[]=x&direction[]=y&page[]=1&perPage=abc&format[]=z');
        self::assertCount(3, $rows);
    }

    #[Test]
    public function theExportAlsoComesAsARealSpreadsheet(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/activities/export.xlsx');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        self::assertResponseHeaderSame(
            'Content-Disposition',
            sprintf('attachment; filename=activities-%s.xlsx', new \DateTimeImmutable('today')->format('Y-m-d')),
        );
        // A zip archive, which is what an .xlsx file is.
        self::assertStringStartsWith("PK\x03\x04", $client->getInternalResponse()->getContent());
    }

    /**
     * Escorts are a collection (ADR 0013): the column lists every name, has no
     * sort link, reaches the export, and shows on a mobile card only when set.
     */
    #[Test]
    public function theIndexAndExportListEveryEscortWithoutMakingThemSortable(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne([
            'date' => new \DateTimeImmutable('2026-08-31'),
            'escorts' => [EscortFactory::createOne(['name' => 'Edna']), EscortFactory::createOne(['name' => 'Sam'])],
        ]);
        ActivityFactory::createOne(['date' => new \DateTimeImmutable('2026-08-30'), 'escorts' => []]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/activities');

        self::assertSame('Accompanied by', $crawler->filter('thead th')->eq(4)->text());
        self::assertCount(0, $crawler->filter('[data-sort-link="escorts"]'));
        self::assertSame('Edna, Sam', $crawler->filter('table tbody tr')->eq(0)->filter('td')->eq(4)->text());
        self::assertSame('—', $crawler->filter('table tbody tr')->eq(1)->filter('td')->eq(4)->text());

        $cards = $crawler->filter('[data-activity-cards] > li');
        self::assertStringContainsString('Accompanied by Edna, Sam', $cards->eq(0)->text());
        self::assertStringNotContainsString('Accompanied by', $cards->eq(1)->text());

        self::assertSame(['Edna, Sam', '—'], array_column(self::exportedRows($client, '/admin/activities/export.csv'), 4));
        self::assertStringContainsString('Accompanied by', $client->getInternalResponse()->getContent());
    }

    /**
     * The volunteer is the only cell linked — in the table and in the mobile
     * card alike. The export keeps the plain name.
     */
    #[Test]
    public function theIndexLinksEachVolunteerToTheirPage(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Naomi', 'lastName' => 'Cherop']);
        ActivityFactory::createOne(['volunteer' => $volunteer]);
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/activities');

        $href = '/admin/volunteers/' . $volunteer->getId();
        $cells = $crawler->filter('table tbody tr')->first()->filter('td');
        self::assertSame($href, $cells->eq(1)->filter('a')->attr('href'));
        self::assertSame('Naomi Cherop', $cells->eq(1)->filter('a')->text());
        foreach ([0, 2, 3, 4, 5, 6] as $unlinked) {
            self::assertCount(0, $cells->eq($unlinked)->filter('a'));
        }
        self::assertSame($href, $crawler->filter('[data-activity-cards] > li')->first()->selectLink('Naomi Cherop')->attr('href'));

        self::assertSame(['Naomi Cherop'], array_column(self::exportedRows($client, '/admin/activities/export.csv'), 1));
    }

    /**
     * The batch form's "Who attended?" field is a group of same-named
     * checkboxes (one per volunteer) — DomCrawler's array-value form
     * shorthand can't target them by entity id (it matches by DOM
     * position instead), so we tick the right DOM nodes directly before
     * building the Form object.
     *
     * @param array<\App\Entity\Volunteer> $volunteers
     */
    private function checkVolunteers(Crawler $crawler, array $volunteers): void
    {
        $ids = array_map(static fn($volunteer) => (string) $volunteer->getId(), $volunteers);
        $crawler->filter('[data-batch-activity-form-target="checkboxes"] input[type="checkbox"]')->each(
            static function (Crawler $node) use ($ids): void {
                $domNode = $node->getNode(0);
                if ($domNode instanceof \DOMElement && \in_array($node->attr('value'), $ids, true)) {
                    $domNode->setAttribute('checked', 'checked');
                }
            },
        );
    }

    /**
     * Ticks exactly the given escort checkboxes, by value — the expanded
     * field's indexes follow the escorts' alphabetical order, which is not
     * something a test should have to know. Passing an empty list clears
     * them: handing form() an empty array is a no-op, not a clear.
     *
     * @param list<int> $ids
     */
    private function checkEscorts(Crawler $crawler, string $field, array $ids): void
    {
        $wanted = array_map(static fn(int $id) => (string) $id, $ids);
        $crawler->filter(sprintf('input[type="checkbox"][name^="%s"]', $field))->each(
            static function (Crawler $node) use ($wanted): void {
                $domNode = $node->getNode(0);
                if (!$domNode instanceof \DOMElement) {
                    return;
                }

                if (\in_array($node->attr('value'), $wanted, true)) {
                    $domNode->setAttribute('checked', 'checked');
                } else {
                    $domNode->removeAttribute('checked');
                }
            },
        );
    }

    /**
     * Re-reads an Activity through a cleared entity manager. The manager
     * still holds the pre-submission object in its identity map, so a
     * plain find() after a form submission can hand back stale state.
     */
    private function reloadActivity(KernelBrowser $client, int $id): Activity
    {
        $manager = $client->getContainer()->get('doctrine')->getManager();
        $manager->clear();
        $activity = $manager->getRepository(Activity::class)->find($id);
        self::assertInstanceOf(Activity::class, $activity);

        return $activity;
    }

    #[Test]
    public function theBrightAchieversWorkedExampleCanBeLoggedEndToEnd(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ronan', 'lastName' => 'Guilloux']);
        $project = ProjectFactory::new()->partner()->create([
            'name' => 'Bright Achievers',
            'partnerOrganizationName' => 'Bright Achievers High School',
        ]);
        $activityType = ActivityTypeFactory::createOne(['name' => 'Computer lessons']);
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $escort = EscortFactory::createOne(['name' => 'Mr Maeba']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);

        $form = $crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'full_day',
            'batch_activity_form[escorts]' => [(string) $escort->getId()],
            'batch_activity_form[notes]' => 'Delivered Computer lessons to students',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/activities');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Ronan Guilloux');
        self::assertSelectorTextContains('body', 'Bright Achievers');
        self::assertSelectorTextContains('body', 'Computer lessons');
        self::assertSelectorTextContains('body', 'Full day');

        $loggedActivity = $client->getContainer()->get('doctrine')->getRepository(Activity::class)->findOneBy([]);
        self::assertInstanceOf(Activity::class, $loggedActivity);
        self::assertSame(['Mr Maeba'], $loggedActivity->getEscortNames());

        $client->request('GET', '/admin/reports/volunteers');
        self::assertSelectorTextContains('body', 'Ronan Guilloux');
        self::assertSelectorTextContains('body', 'Bright Achievers');
    }

    /**
     * Two activities on one day may be real (a morning and an afternoon
     * session), so it's a warning to confirm, never a refusal.
     */
    #[Test]
    public function aVolunteerAlreadyBookedThatDayIsWarnedAboutThenLoggedOnceConfirmed(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Busy']);
        $today = new \DateTimeImmutable('today');
        $booked = ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => $today, 'activityType' => ActivityTypeFactory::createOne(['name' => 'Football session'])]);
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);
        $fields = [
            'batch_activity_form[date]' => $today->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ];

        $crawler = $client->submit($crawler->selectButton('Save')->form($fields));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Ann Busy already has Football session in ' . $booked->getProgram()?->getName(), $crawler->filter('[data-same-day-warning]')->text());
        self::assertCount(1, $client->getContainer()->get('doctrine')->getRepository(Activity::class)->findAll(), 'Nothing logged yet.');

        $form = $crawler->selectButton('Save')->form($fields);
        $box = $form['confirm_same_day'];
        self::assertInstanceOf(ChoiceFormField::class, $box);
        $box->tick();
        $client->submit($form);

        self::assertResponseRedirects('/admin/activities');
        self::assertCount(2, $client->getContainer()->get('doctrine')->getRepository(Activity::class)->findAll());

        // Editing either one warns about the other, not about itself.
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $booked->getId()));
        $crawler = $client->submit($crawler->selectButton('Save')->form(['activity_form[notes]' => 'moved to the afternoon']));
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[data-same-day-warning] li'));
    }

    #[Test]
    public function loggedByIsSetFromTheAuthenticatedUserAndUntouchedOnEdit(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $creator = UserFactory::createOne(['fullName' => 'Original Logger']);
        $editor = UserFactory::createOne(['fullName' => 'Different Editor']);
        $client->loginUser($creator);
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);
        $form = $crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]);
        $client->submit($form);

        $activityRepository = $client->getContainer()->get('doctrine')->getRepository(Activity::class);
        $activityId = $activityRepository->findOneBy([])->getId();
        self::assertSame('Original Logger', $activityRepository->find($activityId)->getLoggedBy()?->getFullName());

        $client->loginUser($editor);
        $crawler = $client->request('GET', "/admin/activities/{$activityId}/edit");
        $form = $crawler->selectButton('Save')->form([
            'activity_form[notes]' => 'fixed a typo',
        ]);
        $client->submit($form);

        $activity = $this->reloadActivity($client, (int) $activityId);
        self::assertSame('Original Logger', $activity->getLoggedBy()?->getFullName());
    }

    #[Test]
    public function escortsCanBeSetAndClearedFromTheSingleActivityEditForm(): void
    {
        $client = static::createClient();
        $escort = EscortFactory::createOne(['name' => 'Mr Maeba']);
        // Two escorts on one group is a real roster line — see ADR 0013.
        $secondEscort = EscortFactory::createOne(['name' => 'Ms Njeri']);
        $activityId = (int) ActivityFactory::createOne(['date' => new \DateTimeImmutable('today')])->getId();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', "/admin/activities/{$activityId}/edit");
        $this->checkEscorts($crawler, 'activity_form[escorts]', [(int) $escort->getId(), (int) $secondEscort->getId()]);
        $client->submit($crawler->selectButton('Save')->form());

        self::assertSame(['Mr Maeba', 'Ms Njeri'], $this->reloadActivity($client, $activityId)->getEscortNames());

        $crawler = $client->request('GET', "/admin/activities/{$activityId}/edit");
        $this->checkEscorts($crawler, 'activity_form[escorts]', []);
        $client->submit($crawler->selectButton('Save')->form());

        self::assertSame([], $this->reloadActivity($client, $activityId)->getEscortNames());
    }

    /**
     * On the edit form, where Activity::validateDurationOther() is the check;
     * the batch form's own is aBatchWithOtherDurationRequiresAFreeTextValue().
     */
    #[Test]
    public function otherDurationRequiresAFreeTextValue(): void
    {
        $client = static::createClient();
        $activity = ActivityFactory::createOne(['date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        $client->submit($crawler->selectButton('Save')->form([
            'activity_form[duration]' => 'other',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please specify the duration when choosing "Other".');
    }

    #[Test]
    public function otherDurationWithAFreeTextValueIsAccepted(): void
    {
        $client = static::createClient();
        $activity = ActivityFactory::createOne(['date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        $client->submit($crawler->selectButton('Save')->form([
            'activity_form[duration]' => 'other',
            'activity_form[durationOther]' => '2.5h',
        ]));

        self::assertResponseRedirects('/admin/activities');
        $client->followRedirect();
        self::assertSelectorTextContains('body', '2.5h');
    }

    #[Test]
    public function aBatchLogsOneActivityPerSelectedVolunteer(): void
    {
        $client = static::createClient();
        $volunteerA = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        $volunteerB = VolunteerFactory::createOne(['firstName' => 'Daniel', 'lastName' => 'Otieno']);
        $project = ProjectFactory::createOne(['name' => 'Beyond Zero clinic']);
        $activityType = ActivityTypeFactory::createOne(['name' => 'Clinic support']);
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $escort = EscortFactory::createOne(['name' => 'Mr Maeba']);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteerA, $volunteerB]);

        $form = $crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
            'batch_activity_form[escorts]' => [(string) $escort->getId()],
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/activities');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Logged 2 activities');

        $activityRepository = $client->getContainer()->get('doctrine')->getRepository(Activity::class);
        $activities = $activityRepository->findAll();
        self::assertCount(2, $activities);
        foreach ($activities as $activity) {
            $activityProject = $activity->getProject();
            self::assertNotNull($activityProject);
            self::assertSame('Beyond Zero clinic', $activityProject->getName());
            self::assertSame(['Mr Maeba'], $activity->getEscortNames());
        }
    }

    #[Test]
    public function savingAndAddingAnotherReturnsToTheBatchForm(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);

        $form = $crawler->selectButton('Save and add another')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/activities/new');
    }

    #[Test]
    public function aBatchRequiresAtLeastOneVolunteer(): void
    {
        $client = static::createClient();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');

        $form = $crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Select at least one volunteer.');
    }

    #[Test]
    public function aBatchWithOtherDurationRequiresAFreeTextValue(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne();
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);

        $form = $crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'other',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please specify the duration when choosing "Other".');
    }

    /**
     * Anyone with a stay is offered, each tagged with the dates their stays
     * cover: the browser narrows the list to the chosen date, so a past
     * session can still name someone who has since left.
     */
    #[Test]
    public function theBatchFormOffersEveryVolunteerWithAStayTaggedWithItsDates(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $active = VolunteerFactory::createOne(['firstName' => 'Still', 'lastName' => 'Here']);
        $gone = VolunteerFactory::new()->inactive()->create(['firstName' => 'Long', 'lastName' => 'Gone']);
        $never = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'No', 'lastName' => 'Stay']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');

        $offered = $crawler
            ->filter('[data-batch-activity-form-target="checkboxes"] input[type="checkbox"]')
            ->extract(['value']);
        self::assertContains((string) $active->getId(), $offered);
        self::assertContains((string) $gone->getId(), $offered);
        self::assertNotContains((string) $never->getId(), $offered);
        self::assertSame(
            $today->modify('-6 months')->format('Y-m-d') . '..' . $today->modify('-5 months')->format('Y-m-d'),
            $crawler->filter(sprintf('input[value="%d"][data-stays]', $gone->getId()))->attr('data-stays'),
        );
    }

    #[Test]
    public function aBatchCanLogAPastSessionForSomebodyWhoHasSinceLeft(): void
    {
        $client = static::createClient();
        $gone = VolunteerFactory::new()->inactive()->create(['firstName' => 'Long', 'lastName' => 'Gone']);
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => ProjectFactory::createOne(), 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$gone]);

        $client->submit($crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => new \DateTimeImmutable('today')->modify('-5 months -3 days')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]));

        self::assertResponseRedirects('/admin/activities');
        ActivityFactory::assert()->count(1);
    }

    #[Test]
    public function editingAnOldActivityKeepsItsSinceDeactivatedVolunteerSelectable(): void
    {
        // Otherwise fixing a typo on a historical entry would force
        // reassigning it to somebody who wasn't there.
        $client = static::createClient();
        $gone = VolunteerFactory::new()->inactive()->create(['firstName' => 'Long', 'lastName' => 'Gone']);
        $activity = ActivityFactory::createOne(['volunteer' => $gone]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        self::assertResponseIsSuccessful();
        self::assertContains(
            (string) $gone->getId(),
            $crawler->filter('#activity_form_volunteer option')->extract(['value']),
        );
        self::assertSame(
            (string) $gone->getId(),
            $crawler->filter('#activity_form_volunteer option[selected]')->attr('value'),
        );
    }

    #[Test]
    public function inactiveEscortsAreNotOfferedOnTheBatchForm(): void
    {
        $client = static::createClient();
        $active = EscortFactory::createOne(['name' => 'Still Here']);
        $gone = EscortFactory::new()->inactive()->create(['name' => 'Long Gone']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');

        $offered = $crawler->filter('input[type="checkbox"][name^="batch_activity_form[escorts]"]')->extract(['value']);
        self::assertContains((string) $active->getId(), $offered);
        self::assertNotContains((string) $gone->getId(), $offered);
    }

    #[Test]
    public function editingAnOldActivityKeepsItsSinceDeactivatedEscort(): void
    {
        // An escort missing from the expanded choices would be silently
        // dropped when the form is saved unchanged.
        $client = static::createClient();
        $gone = EscortFactory::new()->inactive()->create(['name' => 'Long Gone']);
        $activity = ActivityFactory::createOne(['escorts' => [$gone]]);
        $activityId = (int) $activity->getId();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', "/admin/activities/{$activityId}/edit");

        self::assertResponseIsSuccessful();
        $checkbox = $crawler->filter(sprintf('input[name^="activity_form[escorts]"][value="%d"]', $gone->getId()));
        self::assertCount(1, $checkbox);
        self::assertSame('checked', $checkbox->attr('checked'));
        self::assertStringContainsString('Long Gone (inactive)', $crawler->filter(sprintf('label[for="%s"]', $checkbox->attr('id')))->text());

        $client->submit($crawler->selectButton('Save')->form());

        self::assertResponseRedirects();
        self::assertSame(['Long Gone'], $this->reloadActivity($client, $activityId)->getEscortNames());
    }

    #[Test]
    public function theIndexRendersOneMobileCardPerActivityAlongsideTheDesktopTable(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Naomi', 'lastName' => 'Cherop']);
        $activityType = ActivityTypeFactory::createOne(['name' => 'Sports']);
        $program = ProgramFactory::createOne([
            'name' => 'Sports afternoons',
            'project' => ProjectFactory::createOne(['name' => 'Toi School Field']),
            'activityTypes' => [$activityType],
        ]);
        ActivityFactory::createMany(2, [
            'volunteer' => $volunteer,
            'program' => $program,
            'activityType' => $activityType,
            'date' => new \DateTimeImmutable('yesterday'),
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        self::assertResponseIsSuccessful();
        // Both renderings ship in the same response — CSS decides which one
        // is displayed, so the desktop table must survive the card addition.
        self::assertCount(2, $crawler->filter('table tbody tr'));
        $cards = $crawler->filter('[data-activity-cards] > li');
        self::assertCount(2, $cards);
        self::assertStringContainsString('Naomi Cherop', $cards->first()->text());
        self::assertStringContainsString('Toi School Field — Sports afternoons · Sports', $cards->first()->text());
        // Delete stays a real CSRF-protected POST inside the card too.
        self::assertCount(2, $crawler->filter('[data-activity-cards] form[method="post"] input[name="_token"]'));
    }

    #[Test]
    public function deleteRemovesAnActivity(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/activities');
        $client->submitForm('Delete');

        self::assertResponseRedirects('/admin/activities');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'No activities logged yet');
    }

    #[Test]
    public function deleteWithATamperedTokenIsRefused(): void
    {
        $client = static::createClient();
        $activity = ActivityFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        // The token now comes from Twig's csrf_token() rather than from a
        // manager injected into the controller — the branch that catches a
        // wrong one has to stay a flash and a redirect, not a 500.
        $client->request('POST', sprintf('/admin/activities/%d/delete', $activity->getId()), ['_token' => 'not-the-token']);

        self::assertResponseRedirects('/admin/activities');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid security token');
        self::assertCount(1, $client->getCrawler()->filter('table tbody tr'));
    }

    #[Test]
    public function aFutureDatedActivityIsTaggedAsPlannedOnItsMobileCard(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne(['date' => new \DateTimeImmutable('tomorrow')]);
        ActivityFactory::createOne(['date' => new \DateTimeImmutable('today')]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        $cards = $crawler->filter('[data-activity-cards] > li');
        self::assertCount(2, $cards);
        self::assertStringContainsString('Planned', $cards->eq(0)->text());
        self::assertStringNotContainsString('Planned', $cards->eq(1)->text());
    }

    #[Test]
    public function theIndexPaginatesAndTheMobileCardsFollowTheSamePage(): void
    {
        // The two renderings read the same rows, so a page that moved one and
        // not the other would be a silent desktop/mobile split.
        $client = static::createClient();
        ActivityFactory::createMany(26);

        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/activities');
        self::assertCount(25, $crawler->filter('table tbody tr'));
        self::assertCount(25, $crawler->filter('[data-activity-cards] > li'));

        $crawler = $client->request('GET', '/admin/activities?page=2');
        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertCount(1, $crawler->filter('[data-activity-cards] > li'));
    }

    #[Test]
    public function thePaginationControlsSitOutsideTheTableAndStayReachableOnMobile(): void
    {
        $client = static::createClient();
        ActivityFactory::createMany(26);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        // Page links inside <table> would be invalid markup and would break
        // every `table tbody tr` count in this file.
        self::assertCount(0, $crawler->filter('table [data-pagination]'));
        self::assertCount(1, $crawler->filter('[data-pagination]'));
        // ...and outside the `hidden md:block` wrapper, or the card list would
        // be capped at one page with no way forward.
        self::assertCount(0, $crawler->filter('.md\\:hidden [data-pagination-bar]'));
        self::assertCount(1, $crawler->filter('[data-pagination-bar]'));
    }

    /**
     * Volunteer, Project and Activity type all sort on a joined name. The
     * three joins are to-one, so the page size still means what it says.
     */
    #[Test]
    public function theIndexSortsOnAJoinedColumn(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng'])]);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma'])]);

        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/admin/activities?sort=volunteer&direction=asc');
        self::assertStringContainsString('Aisha Achieng', $crawler->filter('table tbody tr')->first()->text());

        $crawler = $client->request('GET', '/admin/activities?sort=volunteer&direction=desc');
        self::assertStringContainsString('Zawadi Zuma', $crawler->filter('table tbody tr')->first()->text());
    }

    /**
     * Duration is stored as the enum values half_day/full_day/other alongside
     * a free-text durationOther, so any ORDER BY on it is arbitrary — it stays
     * out of the sort map, and the header stays plain text.
     */
    #[Test]
    public function theDurationHeaderIsNotSortable(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        self::assertCount(1, $crawler->filter('[data-sort-link="date"]'));
        self::assertCount(0, $crawler->filter('[data-sort-link="duration"]'));
        self::assertSame('Duration', $crawler->filter('thead th')->eq(6)->text());
    }

    #[Test]
    public function theIndexShrugsOffAnUnknownSortColumn(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne(['date' => new \DateTimeImmutable('2026-01-05')]);
        ActivityFactory::createOne(['date' => new \DateTimeImmutable('2026-02-05')]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?sort=duration&direction=asc');

        self::assertResponseIsSuccessful();
        // Untouched default order: newest first.
        self::assertStringContainsString('5 Feb 2026', $crawler->filter('table tbody tr')->first()->text());
    }

    /**
     * The cards have no header row to click, so the mobile control has to
     * emit the same two params — and it has to live outside the table's
     * `hidden md:block` wrapper, like the pagination bar does.
     */
    #[Test]
    public function theMobileSortControlOffersTheSameColumnsAsTheHeaders(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne();

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        self::assertCount(1, $crawler->filter('[data-sort-select]'));
        self::assertCount(0, $crawler->filter('.hidden.md\\:block [data-sort-select]'));

        // The five sortable columns plus the "Newest first" default, and never
        // Duration — the desktop headers and this control offer the same set.
        $options = $crawler->filter('[data-sort-select] select[name="sort"] option')->each(
            static fn(Crawler $option) => $option->attr('value'),
        );
        self::assertSame(['', 'date', 'volunteer', 'project', 'program', 'activityType'], $options);

        self::assertCount(1, $crawler->filter('[data-sort-select] select[name="direction"]'));
    }

    /**
     * Both renderings read the same rows, so a sort that moved one and not the
     * other would be a silent desktop/mobile split.
     */
    #[Test]
    public function theMobileCardsFollowTheSameSortAsTheTable(): void
    {
        $client = static::createClient();
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng'])]);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma'])]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?sort=volunteer&direction=desc');

        self::assertStringContainsString('Zawadi Zuma', $crawler->filter('table tbody tr')->first()->text());
        self::assertStringContainsString('Zawadi Zuma', $crawler->filter('[data-activity-cards] > li')->first()->text());
    }

    /**
     * Both renderings read the same rows, so a filter that narrowed one and
     * not the other would be a silent desktop/mobile split.
     */
    #[Test]
    public function theIndexFiltersByASingleVolunteer(): void
    {
        $client = static::createClient();
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        ActivityFactory::createMany(2, ['volunteer' => $aisha]);
        ActivityFactory::createOne(['volunteer' => VolunteerFactory::createOne(['firstName' => 'Zawadi', 'lastName' => 'Zuma'])]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?volunteer=' . $aisha->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('table tbody tr'));
        self::assertCount(2, $crawler->filter('[data-activity-cards] > li'));
        self::assertStringNotContainsString('Zawadi Zuma', $crawler->filter('table')->text());
        // The heading says whose activities these are.
        self::assertStringContainsString('Aisha Achieng', $crawler->filter('h1')->text());
    }

    /**
     * /reports/volunteers' program tab links here; the filter narrows both renderings
     * and the export, and keeps the volunteer filter alongside it.
     */
    #[Test]
    public function theIndexAndExportFilterByAProgram(): void
    {
        $client = static::createClient();
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        $tuition = ProgramFactory::createOne([
            'name' => 'Computer Tuition',
            'project' => ProjectFactory::createOne(['name' => 'Peggy Lucas school']),
        ]);
        ActivityFactory::createMany(2, ['program' => $tuition, 'volunteer' => $aisha]);
        ActivityFactory::createOne(['program' => $tuition]);
        ActivityFactory::createOne(['volunteer' => $aisha]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?program=' . $tuition->getId());

        self::assertCount(3, $crawler->filter('table tbody tr'));
        self::assertCount(3, $crawler->filter('[data-activity-cards] > li'));
        self::assertStringContainsString('Peggy Lucas school, Computer Tuition', $crawler->filter('h1')->text());
        self::assertSame(
            (string) $tuition->getId(),
            $crawler->filter('#program-filter option[selected]')->attr('value'),
        );
        self::assertSame('Nairobi (HQ)', $crawler->filter('#program-filter optgroup')->attr('label'));

        $both = sprintf('/admin/activities?program=%d&volunteer=%d', $tuition->getId(), $aisha->getId());
        self::assertCount(2, $client->request('GET', $both)->filter('table tbody tr'));

        self::assertCount(3, self::exportedRows($client, '/admin/activities/export.csv?program=' . $tuition->getId()));
    }

    #[Test]
    public function theIndexShrugsOffAnUnusableProgramFilter(): void
    {
        $client = static::createClient();
        ActivityFactory::createMany(3);
        $client->loginUser(UserFactory::createOne());

        foreach (['abc', '0', '999999', '', '[]=1'] as $value) {
            $url = str_starts_with($value, '[') ? '/admin/activities?program' . $value : '/admin/activities?program=' . $value;
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(3, $crawler->filter('table tbody tr'), sprintf('%s should not filter', $url));
        }
    }

    /**
     * The branch comes from each activity's stay (ADR 0026). Stayless
     * volunteers make the factory build that stay at the program's branch;
     * a default one covering today sits at a random branch and would make
     * the counts depend on faker's date. The filter narrows both
     * renderings and the export, combines with the volunteer filter, and
     * rides along on the sort links.
     */
    #[Test]
    public function theIndexAndExportFilterByABranch(): void
    {
        $client = static::createClient();
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $minto = ProjectFactory::createOne(['name' => 'Minto', 'branch' => $mombasa]);
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng', 'stays' => []]);
        ActivityFactory::createOne(['project' => $minto, 'volunteer' => $aisha]);
        ActivityFactory::createOne(['project' => $minto, 'volunteer' => VolunteerFactory::new(['stays' => []])]);
        ActivityFactory::createOne([
            'project' => ProjectFactory::createOne(['branch' => BranchFactory::find(['name' => 'Nairobi (HQ)'])]),
            'volunteer' => VolunteerFactory::new(['stays' => []]),
        ]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?branch=' . $mombasa->getId());

        self::assertCount(2, $crawler->filter('table tbody tr'));
        self::assertCount(2, $crawler->filter('[data-activity-cards] > li'));
        self::assertStringContainsString('Mombasa', $crawler->filter('h1')->text());
        self::assertSame(
            (string) $mombasa->getId(),
            $crawler->filter('#branch-filter option[selected]')->attr('value'),
        );
        self::assertStringContainsString('branch=' . $mombasa->getId(), (string) $crawler->filter('[data-sort-link="date"]')->attr('href'));

        $both = sprintf('/admin/activities?branch=%d&volunteer=%d', $mombasa->getId(), $aisha->getId());
        self::assertCount(1, $client->request('GET', $both)->filter('table tbody tr'));

        self::assertCount(2, self::exportedRows($client, '/admin/activities/export.csv?branch=' . $mombasa->getId()));
    }

    #[Test]
    public function theIndexShrugsOffAnUnusableBranchFilter(): void
    {
        $client = static::createClient();
        ActivityFactory::createMany(3);
        $client->loginUser(UserFactory::createOne());

        foreach (['abc', '0', '999999', '', '[]=1'] as $value) {
            $url = str_starts_with($value, '[') ? '/admin/activities?branch' . $value : '/admin/activities?branch=' . $value;
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(3, $crawler->filter('table tbody tr'), sprintf('%s should not filter', $url));
        }
    }

    /**
     * Same contract as the sort and page params: bad input never 400s or 404s,
     * it just leaves the list alone. `volunteer[]=1` is the one that would
     * throw if the controller read it through InputBag::get()/getInt().
     */
    #[Test]
    public function theIndexShrugsOffAnUnusableVolunteerFilter(): void
    {
        $client = static::createClient();
        ActivityFactory::createMany(3);

        $client->loginUser(UserFactory::createOne());

        foreach (['abc', '0', '999999', ''] as $value) {
            $crawler = $client->request('GET', '/admin/activities?volunteer=' . $value);
            self::assertResponseIsSuccessful();
            self::assertCount(3, $crawler->filter('table tbody tr'), sprintf('?volunteer=%s should not filter', $value));
        }

        $crawler = $client->request('GET', '/admin/activities?volunteer[]=1');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('table tbody tr'));
    }

    /**
     * The batch form's two prefill params get the same contract as the index's
     * filter. These matter more than they look: the home screen links straight
     * to `?project=<id>` and `?date=<Y-m-d>`, so a truncated or hand-edited
     * bookmark of a real link is the failure mode, and `getInt()`/`get()` would
     * answer it with a 400.
     */
    #[Test]
    public function theBatchFormShrugsOffUnusablePrefillParams(): void
    {
        $client = static::createClient();
        ProjectFactory::createOne(['name' => 'Kibera Library']);

        $client->loginUser(UserFactory::createOne());

        foreach (['?project=abc', '?project[]=1', '?project=0', '?project=999999', '?date[]=x', '?date=nonsense', '?volunteer=abc', '?volunteer[]=1', '?volunteer=999999', '?program=abc', '?program[]=1', '?program=999999'] as $query) {
            $client->request('GET', '/admin/activities/new' . $query);
            self::assertResponseIsSuccessful(sprintf('%s should render the form, not fail', $query));
        }
    }

    /**
     * A volunteer's page links here with `?volunteer=<id>`: that person
     * arrives ticked. One the form doesn't offer (no current or upcoming
     * stay) is ignored rather than preselected invisibly.
     */
    #[Test]
    public function theBatchFormPrefillsAVolunteerFromTheQueryString(): void
    {
        $client = static::createClient();
        $here = VolunteerFactory::createOne();
        VolunteerFactory::createOne(); // offered too, but not ticked
        $gone = VolunteerFactory::new()->inactive()->create();
        $client->loginUser(UserFactory::createOne());
        $checked = '[data-batch-activity-form-target="checkboxes"] input[type="checkbox"][checked]';

        $crawler = $client->request('GET', '/admin/activities/new?volunteer=' . $here->getId());
        self::assertSame([(string) $here->getId()], $crawler->filter($checked)->extract(['value']));

        $crawler = $client->request('GET', '/admin/activities/new?volunteer=' . $gone->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($checked));
    }

    /**
     * /matches links here with a program, a volunteer and a date: all three
     * arrive filled in, and the program beats a `?project=` beside it.
     */
    #[Test]
    public function theBatchFormPrefillsAProgramFromTheQueryString(): void
    {
        $client = static::createClient();
        $program = ProgramFactory::createOne();
        ProgramFactory::createOne(['project' => $program->getProject()]);
        $volunteer = VolunteerFactory::createOne();
        $date = new \DateTimeImmutable('today')->modify('+1 day')->format('Y-m-d');
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', sprintf('/admin/activities/new?program=%d&project=%d&volunteer=%d&date=%s', $program->getId(), $program->getProject()?->getId(), $volunteer->getId(), $date));

        self::assertSame([(string) $program->getId()], $crawler->filter('select[name="batch_activity_form[program]"] option[selected]')->extract(['value']));
        self::assertSame([(string) $volunteer->getId()], $crawler->filter('[data-batch-activity-form-target="checkboxes"] input[type="checkbox"][checked]')->extract(['value']));
        self::assertSame($date, $crawler->filter('input[name="batch_activity_form[date]"]')->attr('value'));
    }

    /**
     * The filter lives in the query string beside `page` and `sort`, so every
     * other control has to carry it — drop it and the filter dies on the
     * second page or the first sort click.
     */
    #[Test]
    public function theVolunteerFilterSurvivesSortingAndPaging(): void
    {
        $client = static::createClient();
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        ActivityFactory::createMany(26, ['volunteer' => $aisha]);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities?volunteer=' . $aisha->getId());

        $needle = 'volunteer=' . $aisha->getId();
        self::assertStringContainsString($needle, (string) $crawler->filter('[data-sort-link="date"]')->attr('href'));
        self::assertStringContainsString($needle, (string) $crawler->filter('[data-pagination] a')->first()->attr('href'));
        self::assertCount(1, $crawler->filter('[data-sort-select] input[name="volunteer"]'));
        self::assertCount(1, $crawler->filter('[data-pagination-bar] input[name="volunteer"]'));

        // ...and the filter still holds once you actually follow one.
        $crawler = $client->request('GET', '/admin/activities?volunteer=' . $aisha->getId() . '&page=2');
        self::assertCount(1, $crawler->filter('table tbody tr'));
    }

    /**
     * Unlike the activity forms, which offer active volunteers only: this
     * reads history, so someone who has finished their stint stays findable.
     */
    #[Test]
    public function theVolunteerFilterOffersInactiveVolunteersToo(): void
    {
        $client = static::createClient();
        VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        VolunteerFactory::new()->inactive()->create(['firstName' => 'Zawadi', 'lastName' => 'Zuma']);

        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities');

        $options = $crawler->filter('[data-volunteer-filter] select[name="volunteer"] option')->each(
            static fn(Crawler $option) => trim($option->text()),
        );
        self::assertSame(['All volunteers', 'Aisha Achieng', 'Zawadi Zuma (inactive)'], $options);
        // Outside the `hidden md:block` wrapper, like the pagination bar.
        self::assertCount(0, $crawler->filter('.hidden.md\\:block [data-volunteer-filter]'));
    }

    /**
     * The return trip for the show page's "See in Activities" link. Only a
     * filtered list has one profile to point at — unfiltered, there is no
     * volunteer to view.
     */
    #[Test]
    public function theFilterOffersAProfileLinkOnlyWhileAVolunteerIsSelected(): void
    {
        $client = static::createClient();
        $aisha = VolunteerFactory::createOne(['firstName' => 'Aisha', 'lastName' => 'Achieng']);
        ActivityFactory::createOne(['volunteer' => $aisha]);
        $client->loginUser(UserFactory::createOne());

        self::assertCount(
            0,
            $client->request('GET', '/admin/activities')->filter('[data-volunteer-filter] a'),
            'The unfiltered list has no volunteer to view.',
        );

        $crawler = $client->request('GET', '/admin/activities?volunteer=' . $aisha->getId());
        $link = $crawler->filter('[data-volunteer-filter] a');
        self::assertCount(1, $link);
        self::assertSame("/admin/volunteers/{$aisha->getId()}", $link->attr('href'));

        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Aisha Achieng');
    }

    #[Test]
    public function aBatchTiesEachActivityToTheStayCoveringItsDate(): void
    {
        // Two stays at two branches; the activity's date decides which one.
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $volunteer = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        StayFactory::createOne([
            'volunteer' => $volunteer,
            'branch' => BranchFactory::find(['name' => 'Nairobi (HQ)']),
            'startDate' => $today->modify('-40 days'),
            'endDate' => $today->modify('-10 days'),
        ]);
        StayFactory::createOne([
            'volunteer' => $volunteer,
            'branch' => BranchFactory::find(['name' => 'Mombasa']),
            'startDate' => $today->modify('-5 days'),
            'endDate' => $today->modify('+30 days'),
        ]);
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteer]);

        $client->submit($crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => $today->modify('-20 days')->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]));

        self::assertResponseRedirects('/admin/activities');
        $activities = $client->getContainer()->get('doctrine')->getRepository(Activity::class)->findAll();
        self::assertCount(1, $activities);
        self::assertSame('Nairobi (HQ)', $activities[0]->getStay()?->getBranch()?->getName());
    }

    #[Test]
    public function aBatchIsRefusedWholeWhenAVolunteerHasNoStayThatDay(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $here = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        // Arriving next week: offered by the picker, but not staying today.
        $arriving = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Daniel', 'lastName' => 'Otieno']);
        StayFactory::createOne(['volunteer' => $arriving, 'startDate' => $today->modify('+7 days'), 'endDate' => $today->modify('+30 days')]);
        $project = ProjectFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$here, $arriving]);

        $client->submit($crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => $today->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Daniel Otieno has no stay covering ' . $today->format('j M Y'));
        ActivityFactory::assert()->count(0);
    }

    #[Test]
    public function theEditFormRefusesADateOutsideTheVolunteersStays(): void
    {
        $client = static::createClient();
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        $activity = ActivityFactory::createOne(['volunteer' => $volunteer, 'date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        $client->submit($crawler->selectButton('Save')->form([
            'activity_form[date]' => new \DateTimeImmutable('today')->modify('+6 months')->format('Y-m-d'),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ann Wambui has no stay covering');
    }

    #[Test]
    public function theEditFormRefusesAProgramAtAnotherBranchThanTheStay(): void
    {
        $client = static::createClient();
        // Staying at Nairobi (HQ), the factory default.
        $volunteer = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        $activityType = ActivityTypeFactory::createOne();
        $activity = ActivityFactory::createOne(['volunteer' => $volunteer, 'activityType' => $activityType, 'date' => new \DateTimeImmutable('today')]);
        $project = ProjectFactory::createOne(['name' => 'Minto', 'branch' => BranchFactory::find(['name' => 'Mombasa'])]);
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        $client->submit($crawler->selectButton('Save')->form([
            'activity_form[program]' => (string) $program->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Minto — ' . $program->getName() . ' is a Mombasa program, but on');
        self::assertSelectorTextContains('body', 'Ann Wambui is staying at Nairobi (HQ)');
    }

    #[Test]
    public function aBatchIsRefusedWholeWhenAVolunteerStaysAtAnotherBranch(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $mombasa = BranchFactory::find(['name' => 'Mombasa']);
        $coast = VolunteerFactory::new()->withoutStay()->create(['firstName' => 'Daniel', 'lastName' => 'Otieno']);
        StayFactory::createOne(['volunteer' => $coast, 'branch' => $mombasa]);
        // Staying at Nairobi (HQ), the factory default.
        $city = VolunteerFactory::createOne(['firstName' => 'Ann', 'lastName' => 'Wambui']);
        $project = ProjectFactory::createOne(['branch' => $mombasa]);
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$coast, $city]);

        $client->submit($crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => $today->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ann Wambui is staying at Nairobi (HQ)');
        ActivityFactory::assert()->count(0);
    }

    #[Test]
    public function theBatchFormGroupsProgramsByBranch(): void
    {
        $client = static::createClient();
        ProgramFactory::createOne([
            'name' => 'Orphanage support',
            'project' => ProjectFactory::createOne(['name' => 'Minto', 'branch' => BranchFactory::find(['name' => 'Mombasa'])]),
        ]);
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/activities/new');

        self::assertSelectorTextContains('select[name="batch_activity_form[program]"] optgroup[label="Mombasa"]', 'Minto — Orphanage support');
    }

    /** The type must be one the program offers (ADR 0030). */
    #[Test]
    public function theEditFormRefusesATypeTheProgramDoesNotOffer(): void
    {
        $client = static::createClient();
        $program = ProgramFactory::createOne(['name' => 'School support']);
        $activity = ActivityFactory::createOne(['program' => $program, 'date' => new \DateTimeImmutable('today')]);
        // Offered elsewhere, so the picker lists it.
        $clinic = ActivityTypeFactory::createOne(['name' => 'Clinic support']);
        ProgramFactory::createOne(['activityTypes' => [$clinic]]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', sprintf('/admin/activities/%d/edit', $activity->getId()));

        $client->submit($crawler->selectButton('Save')->form([
            'activity_form[activityType]' => (string) $clinic->getId(),
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "School support doesn't offer Clinic support.");
    }

    #[Test]
    public function aBatchIsRefusedWholeOnADateTheProgramDoesNotCover(): void
    {
        $client = static::createClient();
        $today = new \DateTimeImmutable('today');
        $volunteerA = VolunteerFactory::createOne();
        $volunteerB = VolunteerFactory::createOne();
        $activityType = ActivityTypeFactory::createOne();
        $program = ProgramFactory::createOne([
            'name' => 'Medical camp',
            'activityTypes' => [$activityType],
            'startDate' => $today->modify('+1 day'),
            'endDate' => $today->modify('+3 days'),
        ]);
        $client->loginUser(UserFactory::createOne());
        $crawler = $client->request('GET', '/admin/activities/new');
        $this->checkVolunteers($crawler, [$volunteerA, $volunteerB]);

        $client->submit($crawler->selectButton('Save')->form([
            'batch_activity_form[date]' => $today->format('Y-m-d'),
            'batch_activity_form[program]' => (string) $program->getId(),
            'batch_activity_form[activityType]' => (string) $activityType->getId(),
            'batch_activity_form[duration]' => 'half_day',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "Medical camp doesn't run on " . $today->format('j M Y') . '.');
        ActivityFactory::assert()->count(0);
    }

    #[Test]
    public function theTypePickerListsOnlyTypesSomeProgramOffers(): void
    {
        $client = static::createClient();
        ProgramFactory::createOne(['activityTypes' => [ActivityTypeFactory::createOne(['name' => 'School support'])]]);
        ActivityTypeFactory::createOne(['name' => 'Unused type']);
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin/activities/new');

        self::assertSelectorTextContains('#batch_activity_form_activityType', 'School support');
        self::assertSelectorTextNotContains('#batch_activity_form_activityType', 'Unused type');
    }

    /**
     * The filtering itself is Stimulus; what a functional test can hold is
     * the wiring: the program select carries the controller, and each type
     * names the programs offering it.
     */
    #[Test]
    public function bothActivityFormsWireTheTypeFilterToThePrograms(): void
    {
        $client = static::createClient();
        $shared = ActivityTypeFactory::createOne(['name' => 'School support']);
        $a = ProgramFactory::createOne(['activityTypes' => [$shared]]);
        $b = ProgramFactory::createOne(['activityTypes' => [$shared]]);
        $activity = ActivityFactory::createOne(['program' => $a, 'activityType' => $shared, 'date' => new \DateTimeImmutable('today')]);
        $client->loginUser(UserFactory::createOne());

        foreach ([sprintf('/admin/activities/%d/edit', $activity->getId()) => 'activity_form', '/admin/activities/new' => 'batch_activity_form'] as $url => $name) {
            $crawler = $client->request('GET', $url);

            self::assertCount(1, $crawler->filter("select#{$name}_program[data-controller=\"program-types\"][data-action~=\"program-types#filter\"]"));
            self::assertSame(
                $a->getId() . ' ' . $b->getId(),
                $crawler->filter("#{$name}_activityType option[value=\"{$shared->getId()}\"]")->attr('data-programs'),
            );
        }
    }
}
