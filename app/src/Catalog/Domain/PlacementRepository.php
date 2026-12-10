<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface PlacementRepository
{
    /**
     * @throws DomainConflict when the server already has an active placement in the group
     */
    public function save(Placement $placement): void;

    public function findById(int $id): ?Placement;

    /**
     * Disables at most $limit active placements with expires_at <= $now in one atomic statement,
     * the same transition as Placement::disable(). Concurrent runs skip rows locked by each other.
     */
    public function disableEnded(\DateTimeImmutable $now, int $limit): EndedPlacementsBatch;

    /**
     * @return Page<Placement> newest first
     */
    public function paginate(PageRequest $request, ?int $serverId, ?int $groupId, ?PlacementStatus $status): Page;
}
