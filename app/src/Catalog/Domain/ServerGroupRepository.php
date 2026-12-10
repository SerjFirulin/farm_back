<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Model\ServerGroup;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface ServerGroupRepository
{
    /**
     * @throws DomainConflict when the code is taken within the game
     */
    public function save(ServerGroup $group): void;

    /**
     * @throws DomainConflict when the group has placements (placement history is kept)
     */
    public function remove(ServerGroup $group): void;

    public function findById(int $id): ?ServerGroup;

    /**
     * @return Page<ServerGroup> ordered by position, then id
     */
    public function paginate(PageRequest $request, ?int $gameId): Page;
}
