<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Model\Server;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface ServerRepository
{
    public function save(Server $server): void;

    public function findById(int $id): ?Server;

    /**
     * Atomically adds one like to the displayed counter, so concurrent likes are not lost.
     *
     * @return int the new counter value
     */
    public function incrementLikes(Server $server): int;

    /**
     * @return Page<Server> newest first
     */
    public function paginate(PageRequest $request, ?int $gameId, ?string $search): Page;
}
