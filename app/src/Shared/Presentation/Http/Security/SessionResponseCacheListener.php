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
 * So is every response of the admin API, errors included: it carries personal data,
 * sets the admin session and trusted device cookies (T-030, T-079) and must not stay in a browser or proxy cache (T-115).
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final class SessionResponseCacheListener
{
    private const array SESSION_PATHS = [
        '/api/v1/auth/session',
        '/api/v1/auth/password-reset',
        '/api/v1/auth/password-reset/confirm',
    ];

    private const string ADMIN_PATH = '/api/v1/admin';

    public function __invoke(ResponseEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();

        if (!$this->isAdminPath($path) && !\in_array($path, self::SESSION_PATHS, true)) {
            return;
        }

        $event->getResponse()->headers->set('Cache-Control', 'no-store');
    }

    private function isAdminPath(string $path): bool
    {
        return self::ADMIN_PATH === $path || str_starts_with($path, self::ADMIN_PATH.'/');
    }
}
