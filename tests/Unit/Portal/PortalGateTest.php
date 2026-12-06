<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\PortalGate;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The portal stays a 404 in production until VOLUNTEER_PORTAL_ENABLED is set
 * (ADR 0052). The test env turns it on, so the gate is checked here, alone.
 */
final class PortalGateTest extends TestCase
{
    #[Test]
    public function aClosedPortalAnswers404OnEveryPortalRoute(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new PortalGate(false))($this->event('portal_login'));
    }

    #[Test]
    public function aClosedPortalLeavesTheStaffScreensAlone(): void
    {
        (new PortalGate(false))($this->event('volunteer_index'));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function anOpenPortalLetsEveryRouteThrough(): void
    {
        (new PortalGate(true))($this->event('portal_join'));

        $this->addToAssertionCount(1);
    }

    private function event(string $route): RequestEvent
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        return new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
