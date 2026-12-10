<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

final class UserBlocked extends \DomainException
{
    public function __construct()
    {
        parent::__construct('User account is blocked.');
    }
}
