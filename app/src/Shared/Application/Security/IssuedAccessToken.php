<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

final readonly class IssuedAccessToken
{
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
