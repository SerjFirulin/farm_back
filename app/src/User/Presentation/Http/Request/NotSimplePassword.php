<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use Symfony\Component\Validator\Constraint;

/**
 * A new password of a site user must not be easily guessed (SimplePasswordRule).
 * The error code is returned to clients as violations[].code.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class NotSimplePassword extends Constraint
{
    public const string TOO_SIMPLE_ERROR = 'password_too_simple';

    protected const array ERROR_NAMES = [
        self::TOO_SIMPLE_ERROR => 'TOO_SIMPLE_ERROR',
    ];

    public string $message = 'user.password.too_simple';
}
