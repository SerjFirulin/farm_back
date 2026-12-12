<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Messenger;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Must never carry the token or the link: the serialized message is stored in messenger_messages.
 */
#[Exclude]
final readonly class SendPasswordResetLinkMessage
{
    public function __construct(
        public int $userId,
        public string $locale,
    ) {
    }
}
