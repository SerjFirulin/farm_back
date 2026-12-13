<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * A block of the game page (e.g. "upcoming", "popular"); servers get into it through placements.
 */
class ServerGroup
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    private ?int $id = null;

    private string $code;

    private LocalizedText $title;

    private int $position;

    private bool $active;

    private ?int $serversLimit;

    private ServerGroupSortMode $sortMode;

    private ServerGroupDisplayMode $displayMode;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private Game $game,
        string $code,
        LocalizedText $title,
        int $position,
        bool $active,
        ?int $serversLimit,
        ServerGroupSortMode $sortMode,
        ServerGroupDisplayMode $displayMode,
        \DateTimeImmutable $now,
    ) {
        $this->apply($code, $title, $position, $active, $serversLimit, $sortMode, $displayMode);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function update(
        string $code,
        LocalizedText $title,
        int $position,
        bool $active,
        ?int $serversLimit,
        ServerGroupSortMode $sortMode,
        ServerGroupDisplayMode $displayMode,
        \DateTimeImmutable $now,
    ): void {
        $this->apply($code, $title, $position, $active, $serversLimit, $sortMode, $displayMode);
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Server group is not persisted yet.');
        }

        return $this->id;
    }

    public function game(): Game
    {
        return $this->game;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function title(): LocalizedText
    {
        return $this->title;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Maximum number of servers shown in the block; null means no limit.
     */
    public function serversLimit(): ?int
    {
        return $this->serversLimit;
    }

    public function sortMode(): ServerGroupSortMode
    {
        return $this->sortMode;
    }

    public function displayMode(): ServerGroupDisplayMode
    {
        return $this->displayMode;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function apply(string $code, LocalizedText $title, int $position, bool $active, ?int $serversLimit, ServerGroupSortMode $sortMode, ServerGroupDisplayMode $displayMode): void
    {
        if (1 !== preg_match(self::CODE_PATTERN, $code)) {
            throw new DomainRuleViolation('invalid_group_code', 'Code must start with a latin letter and contain only lowercase letters, digits and "_" (max 64).');
        }

        if ($position < 0) {
            throw new DomainRuleViolation('invalid_position', 'Position must not be negative.');
        }

        if (null !== $serversLimit && $serversLimit < 1) {
            throw new DomainRuleViolation('invalid_servers_limit', 'Servers limit must be greater than 0.');
        }

        $this->code = $code;
        $this->title = $title;
        $this->position = $position;
        $this->active = $active;
        $this->serversLimit = $serversLimit;
        $this->sortMode = $sortMode;
        $this->displayMode = $displayMode;
    }
}
