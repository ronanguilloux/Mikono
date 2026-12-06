<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Factory\ActivityTypeFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverSelect;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Panther\PantherTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
#[SkipDatabaseRollback]
final class VolunteerManagerSmokeTest extends PantherTestCase
{
    #[Test]
    public function loginCreateVolunteerAndActivityShowUpInListAndReports(): void
    {
        UserFactory::createOne(['email' => 'e2e@example.test']);
        $project = ProjectFactory::new()->partner()->create([
            'name' => 'Bright Achievers',
            'partnerOrganizationName' => 'Bright Achievers High School',
        ]);
        $activityType = ActivityTypeFactory::createOne(['name' => 'Computer lessons']);
        $program = ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]]);

        $client = static::createPantherClient();

        // Turbo Drive intercepts every form submission and swaps the page in
        // asynchronously, so each submit needs an explicit wait for the
        // resulting navigation before asserting on the new page.
        $crawler = $client->request('GET', '/admin/login');
        $form = $crawler->selectButton('Sign in')->form([
            '_username' => 'e2e@example.test',
            '_password' => 'password-1234',
        ]);
        $client->submit($form);
        // Signing in lands on the work-focused home screen, not Reports.
        $client->waitForVisibility('#today-heading');
        self::assertSelectorTextContains('#today-heading', "Today's roster");

        $crawler = $client->request('GET', '/admin/volunteers/new');
        $form = $crawler->selectButton('Save')->form([
            'volunteer_form[firstName]' => 'Ronan',
            'volunteer_form[lastName]' => 'Guilloux',
            'volunteer_form[email]' => 'ronan.guilloux@gmail.com',
        ]);
        $client->submit($form);
        // Saving goes straight on to the volunteer's Add-a-stay form.
        $client->wait()->until(static fn(RemoteWebDriver $driver) => str_contains($driver->getCurrentURL(), '/stays/new'));
        self::assertSelectorTextContains('body', 'Ronan Guilloux');

        $volunteerRepository = self::getContainer()->get('doctrine')->getRepository(\App\Entity\Volunteer::class);
        $volunteer = $volunteerRepository->findOneBy(['firstName' => 'Ronan', 'lastName' => 'Guilloux']);
        \assert($volunteer instanceof \App\Entity\Volunteer);
        // A new volunteer has no stay yet, and the activity form only offers
        // volunteers with one (ADR 0026). The Stays screen has its own
        // functional tests; this walk only needs one to exist.
        StayFactory::createOne(['volunteer' => $volunteer]);

        // Arrive the way the volunteer page's "Log activity" does, with the
        // volunteer ticked: the checkboxes sit in a hidden list behind the
        // typeahead, where WebDriver can't click them.
        $client->request('GET', '/admin/activities/new?volunteer=' . $volunteer->getId());
        $client->executeScript(
            sprintf("document.querySelector('input[name=\"batch_activity_form[date]\"]').value = '%s';", new \DateTimeImmutable('today')->format('Y-m-d')),
        );
        new WebDriverSelect($client->findElement(WebDriverBy::name('batch_activity_form[program]')))
            ->selectByValue((string) $program->getId());
        new WebDriverSelect($client->findElement(WebDriverBy::name('batch_activity_form[activityType]')))
            ->selectByValue((string) $activityType->getId());

        // Reject the form once before saving it. Turbo Drive renders a 4xx
        // response but refuses a non-redirect 200 ("Form responses must
        // redirect to another location") — so if the invalid branch ever stops
        // answering 422 the page goes silent here and the VM sees nothing at
        // all. Only a real browser can catch that: WebTestCase reads the
        // re-rendered HTML either way.
        //
        // "Other" with a blank durationOther is the failure a browser can
        // actually submit: the field is required: false, so no HTML5
        // constraint blocks it, and ActivityDuration::checkOtherIsSpecified()
        // rejects it server-side.
        $client->findElement(WebDriverBy::cssSelector('input[value="other"]'))->click();
        $client->findElement(WebDriverBy::cssSelector('button[type=submit]'))->click();
        $client->waitForElementToContain('body', 'Please specify the duration when choosing "Other".');

        $client->findElement(WebDriverBy::cssSelector('input[value="full_day"]'))->click();
        $client->findElement(WebDriverBy::cssSelector('button[type=submit]'))->click();
        $client->wait()->until(static fn(RemoteWebDriver $driver) => !str_contains($driver->getCurrentURL(), '/new'));

        self::assertSelectorTextContains('body', 'Ronan Guilloux');
        self::assertSelectorTextContains('body', 'Bright Achievers');
        self::assertSelectorTextContains('body', 'Computer lessons');

        // The volunteer filter, which only exists once JavaScript runs: a
        // search box (searchable_select_controller) over the hidden select,
        // auto-submitting once a full name matches. Clearing it has to leave
        // NO empty `?volunteer=` behind — every other control on the page
        // carries the query string through, so an empty param would be copied
        // into all of their links and never go away. Only a real browser can
        // catch that.
        $filterOn = static fn(RemoteWebDriver $driver) => str_contains($driver->getCurrentURL(), 'volunteer=' . $volunteer->getId());
        self::assertSame('input', $client->findElement(WebDriverBy::id('volunteer-filter'))->getTagName());
        $client->findElement(WebDriverBy::id('volunteer-filter'))->sendKeys('Ronan Guilloux');
        $client->wait()->until($filterOn);
        self::assertSelectorTextContains('body', 'Ronan Guilloux');

        $client->findElement(WebDriverBy::id('volunteer-filter'))->clear();
        $client->wait()->until(static fn(RemoteWebDriver $driver) => !str_contains($driver->getCurrentURL(), 'volunteer='));

        $client->request('GET', '/admin/reports/volunteers');
        self::assertSelectorTextContains('body', 'Ronan Guilloux');

        // The breakdowns are tabbed now, and unlike the DomCrawler used by the
        // functional tests, Panther reads only what is actually visible — the
        // project name lives on the other tab (and in the print-only panel).
        $client->request('GET', '/admin/reports/volunteers?tab=project');
        self::assertSelectorTextContains('body', 'Bright Achievers');

        $client->getWebDriver()->manage()->window()->setSize(new WebDriverDimension(375, 812));
        self::assertSelectorIsNotVisible('[data-nav-target="menu"]');
        $client->findElement(WebDriverBy::cssSelector('[data-action="nav#toggle"]'))->click();
        self::assertSelectorIsVisible('[data-nav-target="menu"]');
    }
}
