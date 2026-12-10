<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

final class InvalidCredentials extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Invalid credentials.');
    }
}
