<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Every response of the browser session endpoints, errors included, is "no-store":
 * they set or clear the session cookie and depend on it.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final class SessionResponseCacheListener
{
    private const array SESSION_PATHS = ['/api/v1/auth/session', '/api/v1/admin/auth/session'];

    public function __invoke(ResponseEvent $event): void
    {
        if (!\in_array($event->getRequest()->getPathInfo(), self::SESSION_PATHS, true)) {
            return;
        }

        $event->getResponse()->headers->set('Cache-Control', 'no-store');
    }
}
