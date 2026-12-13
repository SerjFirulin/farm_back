<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Messenger;

use App\Shared\Domain\Locale;
use App\User\Application\PasswordReset;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendPasswordResetLinkHandler
{
    public function __construct(
        private PasswordReset $passwordReset,
    ) {
    }

    public function __invoke(SendPasswordResetLinkMessage $message): void
    {
        $this->passwordReset->sendLink($message->userId, Locale::from($message->locale));
    }
}
