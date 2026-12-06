<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\AchievementFactory;
use App\Factory\ActivityFactory;
use App\Factory\ActivityTypeFactory;
use App\Factory\BeneficiaryGroupFactory;
use App\Factory\IndicatorFactory;
use App\Factory\BranchFactory;
use App\Factory\EscortFactory;
use App\Factory\ProgramFactory;
use App\Factory\ProjectFactory;
use App\Factory\SkillFactory;
use App\Factory\SourceFactory;
use App\Factory\UserFactory;
use App\Factory\VolunteerFactory;
use App\Portal\PortalStep;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Walks every GET route the router knows about, so a screen nobody wrote a
 * test for still cannot 500 or lose its login requirement unnoticed. A route
 * added tomorrow joins both passes for free.
 */
#[ResetDatabase]
final class RouteSmokeTest extends WebTestCase
{
    /**
     * Route-name prefix => the seeded entity whose id fills that route's
     * `{id}`. Longest first: `activity_type_` must win over `activity_`.
     */
    private const array ID_PREFIXES = ['achievement_', 'activity_type_', 'activity_', 'beneficiary_group_', 'branch_', 'escort_', 'indicator_', 'program_', 'project_', 'skill_', 'source_', 'stay_', 'user_', 'volunteer_'];

    #[Test]
    public function everyGetRouteRendersWithoutAServerError(): void
    {
        $client = static::createClient();
        // WebTestCase otherwise renders the error page and hands back a 500,
        // which reads as "assertion failed" with no stack trace.
        $client->catchExceptions(false);
        $ids = self::seedOneOfEach();
        // /users is #[IsGranted('ROLE_ADMIN')]; a plain ROLE_USER walk would
        // assert 403s and prove nothing about those four screens.
        $client->loginUser(UserFactory::new()->admin()->create());

        foreach (self::walkableRoutes($client, $ids) as $name => $url) {
            // Authenticated, /login redirects to app_home rather than rendering.
            if ('app_login' === $name) {
                continue;
            }

            // The volunteer portal is its own firewall (ADR 0052): a staff
            // session means nothing there, so its pages ask for a volunteer
            // login. That redirect is the security layer's answer to an
            // exception, which catchExceptions(false) would let escape.
            if (str_starts_with($name, 'portal_')) {
                $client->catchExceptions(true);
                $client->request('GET', $url);
                $client->catchExceptions(false);
                self::assertPortalRoute($name, $url);

                continue;
            }

            $client->request('GET', $url);

            // No screen of its own: config/routes.yaml sends it home.
            if ('reports_redirect' === $name) {
                self::assertResponseRedirects('/admin', 301);

                continue;
            }

            // 2xx, not merely "below 500": a missing fixture would 404 here,
            // and a `< 500` assertion would pass vacuously while hiding the
            // very server errors this walk exists to find.
            self::assertResponseIsSuccessful(\sprintf('Route "%s" (%s) did not render.', $name, $url));
        }
    }

    #[Test]
    public function everyGetRouteRedirectsAnonymousVisitorsToLogin(): void
    {
        $client = static::createClient();
        $ids = self::seedOneOfEach();

        foreach (self::walkableRoutes($client, $ids) as $name => $url) {
            $client->request('GET', $url);

            if ('app_login' === $name) {
                self::assertResponseIsSuccessful('The login page must stay public.');

                continue;
            }

            if (self::assertPortalRoute($name, $url)) {
                continue;
            }

            self::assertResponseRedirects(
                '/admin/login',
                message: \sprintf('Route "%s" (%s) is reachable without logging in.', $name, $url),
            );
        }
    }

    /**
     * @return array<string, int> entity key => id, for `{id}` substitution
     */
    private static function seedOneOfEach(): array
    {
        $activity = ActivityFactory::createOne([
            // With a photo, or /volunteers/{id}/photo would 404.
            'volunteer' => $volunteer = VolunteerFactory::new()->withPhoto()->create(),
            'project' => $project = ProjectFactory::createOne(),
            'activityType' => $activityType = ActivityTypeFactory::createOne(),
            'escorts' => [$escort = EscortFactory::createOne()],
        ]);

        return [
            'achievement_' => (int) AchievementFactory::createOne(['stay' => $activity->getStay(), 'project' => $project])->getId(),
            'activity_type_' => (int) $activityType->getId(),
            'activity_' => (int) $activity->getId(),
            'branch_' => (int) BranchFactory::createOne()->getId(),
            'escort_' => (int) $escort->getId(),
            'program_' => (int) ProgramFactory::createOne(['project' => $project, 'activityTypes' => [$activityType]])->getId(),
            'project_' => (int) $project->getId(),
            'beneficiary_group_' => (int) BeneficiaryGroupFactory::createOne()->getId(),
            'indicator_' => (int) IndicatorFactory::createOne()->getId(),
            'skill_' => (int) SkillFactory::createOne()->getId(),
            'source_' => (int) SourceFactory::createOne()->getId(),
            'stay_' => (int) $activity->getStay()?->getId(),
            'user_' => (int) UserFactory::createOne()->getId(),
            'volunteer_' => (int) $volunteer->getId(),
        ];
    }

    /**
     * @param array<string, int> $ids
     *
     * @return array<string, string> route name => generated URL
     */
    private static function walkableRoutes(KernelBrowser $client, array $ids): array
    {
        $router = $client->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $urls = [];

        foreach ($router->getRouteCollection() as $name => $route) {
            $methods = $route->getMethods();

            if ([] !== $methods && !\in_array('GET', $methods, true)) {
                continue;
            }

            // Framework and UX internals (_profiler, _wdt, ux_live_component)
            // are not this app's screens, and app_logout (like portal_logout)
            // would end a session halfway through the loop.
            // /api and /mcp answer a token, not a session, and the OAuth routes
            // answer no one: tests/Functional/Api/ walks those.
            if (str_starts_with($name, '_') || str_starts_with($name, 'ux_') || 'app_logout' === $name
                || 'portal_logout' === $name || str_starts_with($name, 'api_') || str_starts_with($name, 'oauth')) {
                continue;
            }

            $parameters = [];

            if (str_contains($route->getPath(), '{id}')) {
                $parameters['id'] = $ids[self::idPrefixFor($name)];
            }

            if (str_contains($route->getPath(), '{step}')) {
                $parameters['step'] = PortalStep::About->value;
            }

            $urls[$name] = $router->generate($name, $parameters);
        }

        self::assertNotEmpty($urls, 'The router returned no walkable GET routes.');

        return $urls;
    }

    /**
     * Every staff screen lives under /admin, and the root belongs to the
     * volunteer portal (ADR 0053). A staff controller left outside
     * src/Controller/Admin/ would land at the root, under the volunteers'
     * firewall: this is where that shows.
     */
    #[Test]
    public function everyStaffRouteLivesUnderAdmin(): void
    {
        $client = static::createClient();
        $router = $client->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        foreach ($router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            // The portal, the API, MCP and OAuth stay at the root on purpose,
            // and so do the framework's and UX's own routes.
            if (str_starts_with($name, 'portal_') || str_starts_with($name, '_') || str_starts_with($name, 'ux_')
                || str_starts_with($name, 'api_') || str_starts_with($name, 'oauth')
                || 1 === preg_match('#^/(api|mcp|\.well-known|authorize|token|device-code)(/|$)#', $path)) {
                continue;
            }

            self::assertStringStartsWith('/admin', $path, \sprintf('Route "%s" (%s) is a staff screen outside /admin: move its controller to src/Controller/Admin/.', $name, $path));
        }
    }

    /**
     * The portal's routes answer the same to anyone outside its own firewall,
     * staff or anonymous: the front door sends to the sign-up, sign-up,
     * privacy notice and login are public, and everything else asks a
     * volunteer to log in (ADR 0052, ADR 0053). True when $name is one of
     * them, and its response was asserted.
     */
    private static function assertPortalRoute(string $name, string $url): bool
    {
        if (!str_starts_with($name, 'portal_')) {
            return false;
        }

        if ('portal_home' === $name) {
            self::assertResponseRedirects('/join', message: 'The front door sends anyone not signed in as a volunteer to the sign-up.');
        } elseif (\in_array($name, ['portal_join', 'portal_privacy', 'portal_login'], true)) {
            self::assertResponseIsSuccessful(\sprintf('Portal route "%s" (%s) must stay public.', $name, $url));
        } else {
            self::assertResponseRedirects('/login', message: \sprintf('Portal route "%s" (%s) is reachable without a volunteer login.', $name, $url));
        }

        return true;
    }

    private static function idPrefixFor(string $routeName): string
    {
        foreach (self::ID_PREFIXES as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return $prefix;
            }
        }

        self::fail(\sprintf('Route "%s" takes an {id} but no fixture is seeded for it.', $routeName));
    }
}
