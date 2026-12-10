<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

interface PasswordHasher
{
    public function hash(#[\SensitiveParameter] string $plainPassword): string;

    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool;
}
