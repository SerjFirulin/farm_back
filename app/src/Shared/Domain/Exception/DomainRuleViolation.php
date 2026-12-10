<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * Input is well-formed but breaks a business rule.
 */
final class DomainRuleViolation extends \DomainException
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $violations = [],
    ) {
        parent::__construct($message);
    }
}
