<?php

declare(strict_types=1);

namespace App\Admin\Application;

final readonly class IssuedTrustedDevice
{
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
