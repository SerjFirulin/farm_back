<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * On/off switch of the whole collection (code "all") or of one section (the section code).
 * A switch without a record is off.
 */
class CollectionSwitch
{
    public const string COLLECTION = 'all';

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private string $code,
        private bool $enabled,
        \DateTimeImmutable $now,
    ) {
        $this->updatedAt = $now;
    }

    public function change(bool $enabled, \DateTimeImmutable $now): void
    {
        if ($enabled === $this->enabled) {
            return;
        }

        $this->enabled = $enabled;
        $this->updatedAt = $now;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
