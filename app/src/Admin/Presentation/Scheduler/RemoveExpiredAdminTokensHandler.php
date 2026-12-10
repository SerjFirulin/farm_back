<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Scheduler;

use App\Admin\Application\AdminAuthentication;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RemoveExpiredAdminTokensHandler
{
    public function __construct(
        private AdminAuthentication $authentication,
    ) {
    }

    public function __invoke(RemoveExpiredAdminTokensMessage $message): void
    {
        $this->authentication->removeExpiredTokens();
    }
}
