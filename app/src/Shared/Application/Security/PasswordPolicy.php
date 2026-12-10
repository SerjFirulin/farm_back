<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

final class PasswordPolicy
{
    public const int MIN_LENGTH = 8;

    /** Upper bound protects the hasher from oversized input. */
    public const int MAX_LENGTH = 4096;
}
