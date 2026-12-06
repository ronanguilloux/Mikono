<?php

declare(strict_types=1);

namespace App\Portal;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps the whole portal a 404 while VOLUNTEER_PORTAL_ENABLED is off, which it
 * is in production until UCESCO has agreed the privacy notice and volunteers
 * can reset a forgotten password (ADR 0052).
 *
 * After routing (priority 32), so the route name is known, and before the
 * firewall (priority 8), so even the login check never runs.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
final readonly class PortalGate
{
    public function __construct(
        #[Autowire('%env(bool:VOLUNTEER_PORTAL_ENABLED)%')]
        private bool $enabled,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if ($this->enabled || !$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');
        if (\is_string($route) && str_starts_with($route, 'portal_')) {
            throw new NotFoundHttpException('The volunteer portal is not open yet.');
        }
    }
}
