<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * A game is a catalog category that servers belong to.
 */
class Game
{
    public const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    private ?int $id = null;

    private string $slug;

    private LocalizedText $name;

    private int $position;

    private bool $active;

    private ?MediaFile $logo = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(string $slug, LocalizedText $name, int $position, bool $active, \DateTimeImmutable $now)
    {
        $this->apply($slug, $name, $position, $active);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(string $slug, LocalizedText $name, int $position, bool $active, \DateTimeImmutable $now): void
    {
        $this->apply($slug, $name, $position, $active);
        $this->updatedAt = $now;
    }

    public function changeLogo(?MediaFile $logo, \DateTimeImmutable $now): void
    {
        $this->logo = $logo;
        $this->updatedAt = $now;
    }

    public function logo(): ?MediaFile
    {
        return $this->logo;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Game is not persisted yet.');
        }

        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): LocalizedText
    {
        return $this->name;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function apply(string $slug, LocalizedText $name, int $position, bool $active): void
    {
        if (1 !== preg_match(self::SLUG_PATTERN, $slug)) {
            throw new DomainRuleViolation('invalid_slug', 'Slug may contain only lowercase latin letters, digits and single hyphens.');
        }

        if ($position < 0) {
            throw new DomainRuleViolation('invalid_position', 'Position must not be negative.');
        }

        $this->slug = $slug;
        $this->name = $name;
        $this->position = $position;
        $this->active = $active;
    }
}
