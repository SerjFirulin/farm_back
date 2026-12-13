<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Every response of the browser session endpoints, errors included, is "no-store":
 * they set or clear the session cookie and depend on it.
 * The password reset endpoints are "no-store" as well: they handle a reset link and clear the cookie.
 * So is the administrator token sign-in: it sets the trusted device cookie (T-079).
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final class SessionResponseCacheListener
{
    private const array SESSION_PATHS = [
        '/api/v1/auth/session',
        '/api/v1/admin/auth/session',
        '/api/v1/admin/auth/login',
        '/api/v1/auth/password-reset',
        '/api/v1/auth/password-reset/confirm',
    ];

    public function __invoke(ResponseEvent $event): void
    {
        if (!\in_array($event->getRequest()->getPathInfo(), self::SESSION_PATHS, true)) {
            return;
        }

        $event->getResponse()->headers->set('Cache-Control', 'no-store');
    }
}
