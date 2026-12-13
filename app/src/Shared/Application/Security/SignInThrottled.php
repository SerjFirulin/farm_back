<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

final class SignInThrottled extends \RuntimeException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct('Too many failed sign-in attempts.');
    }
}
