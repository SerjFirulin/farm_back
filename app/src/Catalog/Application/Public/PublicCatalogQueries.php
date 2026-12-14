<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

/**
 * Read side of the public catalog. A server is visible when it is active and has a current placement:
 * active status, started (starts_at <= now) and not ended (expires_at > now), in an active group.
 */
interface PublicCatalogQueries
{
    /**
     * @return list<Game> active games ordered by position, then id
     */
    public function activeGames(): array;

    public function findActiveGame(string $slug): ?Game;

    /**
     * @return list<ServerGroup> active groups ordered by position, then id
     */
    public function activeGroups(Game $game): array;

    /**
     * Current placements of visible servers in active groups, ordered within each group:
     * premium by position, then standard by the sort mode of the group.
     *
     * @return list<Placement>
     */
    public function currentPlacements(Game $game, \DateTimeImmutable $now): array;

    /**
     * The server if it is currently shown in the catalog of an active game.
     */
    public function findVisibleServer(int $id, \DateTimeImmutable $now): ?Server;

    /**
     * @return Page<Server>
     */
    public function searchVisibleServers(Game $game, \DateTimeImmutable $now, ServerCriteria $criteria, PageRequest $request): Page;

    /**
     * Visible servers of the game with an opening date on or after the date, in no particular order.
     *
     * @param \DateTimeImmutable $fromDate a date value; its time and time zone are ignored
     *
     * @return list<Server>
     */
    public function visibleServersOpeningFrom(Game $game, \DateTimeImmutable $now, \DateTimeImmutable $fromDate): array;

    /**
     * @param AttributeFilter|null $filter null counts all visible servers of the game
     */
    public function countVisibleServers(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): int;

    /**
     * Template attribute values of every visible server of the game, as stored: field key => value.
     *
     * @return list<array<string, mixed>>
     */
    public function visibleAttributeValues(Game $game, \DateTimeImmutable $now): array;

    /**
     * Latest moment a visible server of the game changed: the server was edited, or its current placement was created,
     * edited or started. Null when the game has no visible servers matching the filter.
     *
     * @param AttributeFilter|null $filter null takes all visible servers of the game
     */
    public function lastVisibleServerChange(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): ?\DateTimeImmutable;

    /**
     * @return list<AttributeTemplate>
     */
    public function templates(Game $game): array;

    /**
     * Nearest moment after $now when a placement of the game starts or ends, i.e. visibility changes.
     */
    public function nextVisibilityChange(Game $game, \DateTimeImmutable $now): ?\DateTimeImmutable;
}
