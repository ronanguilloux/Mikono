<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\ActivityFactory;
use App\Factory\StayFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Every form field that picks from a Settings list carries a "⚙ Manage" link
 * to that list (ManageLinkTypeExtension). The achievement form is covered in
 * AchievementControllerTest; this walks the rest, new and edit alike.
 */
#[ResetDatabase]
final class ManageLinkTest extends WebTestCase
{
    #[Test]
    public function everyFieldPickingFromASettingsListLinksToIt(): void
    {
        $client = static::createClient();
        $activity = ActivityFactory::createOne();
        $stay = StayFactory::createOne();
        $volunteerId = $stay->getVolunteer()?->getId();
        $program = $activity->getProgram();
        $client->loginUser(UserFactory::createOne());

        $activityLinks = ['/admin/activity-types', '/admin/escorts', '/admin/programs'];
        $volunteerLinks = ['/admin/skills', '/admin/sources'];
        $programLinks = ['/admin/activity-types', '/admin/beneficiary-groups', '/admin/projects', '/admin/skills'];
        $expected = [
            '/admin/activities/new' => $activityLinks,
            "/admin/activities/{$activity->getId()}/edit" => $activityLinks,
            '/admin/volunteers/new' => $volunteerLinks,
            "/admin/volunteers/{$volunteerId}/edit" => $volunteerLinks,
            '/admin/projects/new' => ['/admin/branches'],
            "/admin/projects/{$program?->getProject()?->getId()}/edit" => ['/admin/branches'],
            '/admin/programs/new' => $programLinks,
            "/admin/programs/{$program?->getId()}/edit" => $programLinks,
            "/admin/volunteers/{$volunteerId}/stays/new" => ['/admin/branches'],
            "/admin/stays/{$stay->getId()}/edit" => ['/admin/branches'],
            // Nothing on a branch picks from another list.
            '/admin/branches/new' => [],
        ];

        foreach ($expected as $path => $hrefs) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);

            $links = $crawler->filter('a[data-manage-link]');
            $found = $links->each(static fn($link) => (string) $link->attr('href'));
            sort($found);
            self::assertSame($hrefs, $found, $path);

            self::assertSame(array_fill(0, \count($hrefs), '_blank'), $links->each(static fn($link) => $link->attr('target')), $path);
            self::assertCount(0, $crawler->filter('label a[data-manage-link]'), $path);

            // Each row names a field the page really has, or the refresh
            // controller would look for an element that isn't there.
            $crawler->filter('[data-controller~="manage-link"]')->each(function ($row) use ($crawler, $path): void {
                $fieldId = (string) $row->attr('data-manage-link-field-value');
                self::assertCount(1, $crawler->filter('#' . $fieldId), "{$path} #{$fieldId}");
            });
        }
    }
}
