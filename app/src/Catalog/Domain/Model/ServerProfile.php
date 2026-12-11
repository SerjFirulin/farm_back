<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Common server fields filled in by the administrator.
 */
final readonly class ServerProfile
{
    public function __construct(
        public string $name,
        public string $url,
        public ?LocalizedText $description,
        public int $likesCount,
        public int $online,
        public ?int $maxOnline,
        public ?\DateTimeImmutable $openingDate,
        /** Time of day in Moscow time; the date part is not used. */
        public ?\DateTimeImmutable $openingTime,
    ) {
        if ('' === trim($name)) {
            throw new DomainRuleViolation('invalid_server_name', 'Server name must not be empty.');
        }

        if ('' === trim($url)) {
            throw new DomainRuleViolation('invalid_server_url', 'Server URL must not be empty.');
        }

        if ($likesCount < 0 || $online < 0 || (null !== $maxOnline && $maxOnline < 0)) {
            throw new DomainRuleViolation('invalid_counter', 'Likes, online and max online must not be negative.');
        }
    }
}
