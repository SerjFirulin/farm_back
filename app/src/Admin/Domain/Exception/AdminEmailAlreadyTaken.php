<?php

declare(strict_types=1);

namespace App\Admin\Domain\Exception;

final class AdminEmailAlreadyTaken extends \DomainException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Admin with this email already exists.', 0, $previous);
    }
}
