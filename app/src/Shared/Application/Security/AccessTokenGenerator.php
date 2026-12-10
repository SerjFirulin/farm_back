<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

/**
 * Opaque bearer tokens: the client receives the plain value once,
 * only its SHA-256 hash is stored.
 */
final class AccessTokenGenerator
{
    private const int TOKEN_BYTES = 32;

    public function generate(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    public function hash(#[\SensitiveParameter] string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
