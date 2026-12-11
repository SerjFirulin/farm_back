<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

interface PasswordHasher
{
    public function hash(#[\SensitiveParameter] string $plainPassword): string;

    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool;

    /**
     * Hash of a random password made with the current algorithm and parameters.
     * Login verifies it when the account is not found, so the response time does not reveal registered emails.
     */
    public function dummyHash(): string;
}
