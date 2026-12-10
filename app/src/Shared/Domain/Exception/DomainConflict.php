<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * The operation conflicts with the current state: uniqueness, dependent records.
 */
final class DomainConflict extends \DomainException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
