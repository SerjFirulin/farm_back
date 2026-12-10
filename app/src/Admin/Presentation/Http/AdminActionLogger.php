<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Domain\AdminActionLog;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Records every successful change (non-GET request) an administrator makes through /api/v1/admin/.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class AdminActionLogger
{
    private const array READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private AdminActionLog $log,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $status = $event->getResponse()->getStatusCode();

        if (!$event->isMainRequest()
            || \in_array($request->getMethod(), self::READ_METHODS, true)
            || !str_starts_with($request->getPathInfo(), '/api/v1/admin/')
            || $status >= 400) {
            return;
        }

        $admin = $this->security->getUser();

        if (!$admin instanceof AuthenticatedAdmin) {
            return;
        }

        $this->log->record($admin->adminId, $request->getMethod(), $request->getPathInfo(), $status, $this->clock->now());
    }
}
