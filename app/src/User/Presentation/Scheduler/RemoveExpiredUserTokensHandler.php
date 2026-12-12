<?php

declare(strict_types=1);

namespace App\User\Presentation\Scheduler;

use App\User\Application\PasswordReset;
use App\User\Application\UserAuthentication;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Removes expired access tokens and expired password reset tokens of site users.
 */
#[AsMessageHandler]
final readonly class RemoveExpiredUserTokensHandler
{
    public function __construct(
        private UserAuthentication $authentication,
        private PasswordReset $passwordReset,
    ) {
    }

    public function __invoke(RemoveExpiredUserTokensMessage $message): void
    {
        $this->authentication->removeExpiredTokens();
        $this->passwordReset->removeExpiredTokens();
    }
}
