<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Messenger;

use App\Shared\Domain\Locale;
use App\User\Application\PasswordResetLinkQueue;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerPasswordResetLinkQueue implements PasswordResetLinkQueue
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    public function enqueue(int $userId, Locale $locale): void
    {
        $this->bus->dispatch(new SendPasswordResetLinkMessage($userId, $locale->value));
    }
}
