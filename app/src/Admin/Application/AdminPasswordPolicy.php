<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Shared\Application\Security\PasswordPolicy;

/**
 * Length of a new or changed password of an administration panel account (any role).
 * Sign-in does not check it: older passwords of 8 to 11 characters keep working.
 */
final class AdminPasswordPolicy
{
    public const int MIN_LENGTH = 12;

    public const int MAX_LENGTH = PasswordPolicy::MAX_LENGTH;
}
