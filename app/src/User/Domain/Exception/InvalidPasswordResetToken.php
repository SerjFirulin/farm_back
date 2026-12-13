<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

/**
 * The reason (unknown, expired, used, replaced token, blocked user) is deliberately not told apart.
 */
final class InvalidPasswordResetToken extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The password reset link is invalid or has expired.');
    }
}
