<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A slot of a server in one catalog group with its own term and position.
 * Placements are never deleted: disabled and expired ones form the placement history.
 */
class Placement
{
    private ?int $id = null;

    private PlacementTerms $terms;

    private PlacementStatus $status = PlacementStatus::Active;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private Server $server,
        private ServerGroup $group,
        PlacementTerms $terms,
        \DateTimeImmutable $now,
    ) {
        if ($server->game() !== $group->game()) {
            throw new DomainRuleViolation('group_game_mismatch', 'Server and group belong to different games.');
        }

        self::assertNotEnded($terms, $now);

        $this->terms = $terms;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @throws DomainRuleViolation when an active placement would get an already ended term
     */
    public function changeTerms(PlacementTerms $terms, \DateTimeImmutable $now): void
    {
        if (PlacementStatus::Active === $this->status) {
            self::assertNotEnded($terms, $now);
        }

        $this->terms = $terms;
        $this->updatedAt = $now;
    }

    public function disable(\DateTimeImmutable $now): void
    {
        $this->status = PlacementStatus::Disabled;
        $this->updatedAt = $now;
    }

    /**
     * @throws DomainRuleViolation when the term has already ended
     */
    public function enable(\DateTimeImmutable $now): void
    {
        self::assertNotEnded($this->terms, $now);

        $this->status = PlacementStatus::Active;
        $this->updatedAt = $now;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Placement is not persisted yet.');
        }

        return $this->id;
    }

    public function server(): Server
    {
        return $this->server;
    }

    public function group(): ServerGroup
    {
        return $this->group;
    }

    public function terms(): PlacementTerms
    {
        return $this->terms;
    }

    public function status(): PlacementStatus
    {
        return $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertNotEnded(PlacementTerms $terms, \DateTimeImmutable $now): void
    {
        if ($terms->expiresAt <= $now) {
            throw new DomainRuleViolation('placement_expired', 'Active placement must expire in the future; extend the expiration date.');
        }
    }
}
