<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Scheduler;

use App\Admin\Application\AdminSignInFailureRetention;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RemoveExpiredAdminSignInFailuresHandler
{
    public function __construct(
        private AdminSignInFailureRetention $retention,
    ) {
    }

    public function __invoke(RemoveExpiredAdminSignInFailuresMessage $message): void
    {
        $this->retention->removeExpired();
    }
}
