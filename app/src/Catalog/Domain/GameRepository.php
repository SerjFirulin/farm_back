<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface GameRepository
{
    /**
     * Persists a new or changed game.
     *
     * @throws DomainConflict when the slug is taken
     */
    public function save(Game $game): void;

    /**
     * @throws DomainConflict when templates, servers or groups still reference the game
     */
    public function remove(Game $game): void;

    public function findById(int $id): ?Game;

    public function findBySlug(string $slug): ?Game;

    /**
     * @return Page<Game> ordered by position, then id
     */
    public function paginate(PageRequest $request, ?string $search): Page;
}
