<?php

declare(strict_types=1);

namespace App\User\Presentation\Scheduler;

use App\User\Application\UserAuthentication;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RemoveExpiredUserTokensHandler
{
    public function __construct(
        private UserAuthentication $authentication,
    ) {
    }

    public function __invoke(RemoveExpiredUserTokensMessage $message): void
    {
        $this->authentication->removeExpiredTokens();
    }
}
