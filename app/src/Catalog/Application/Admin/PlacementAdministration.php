<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\PlacementRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class PlacementAdministration
{
    public function __construct(
        private PlacementRepository $placements,
        private ServerAdministration $servers,
        private ServerGroupAdministration $groups,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(int $serverId, int $groupId, PlacementTerms $terms): Placement
    {
        $placement = new Placement(
            $this->servers->get($serverId),
            $this->groups->get($groupId),
            $terms,
            $this->clock->now(),
        );

        return $this->store($placement);
    }

    /**
     * Changes type, position or term, e.g. to extend the placement.
     */
    public function changeTerms(int $id, PlacementTerms $terms): Placement
    {
        $placement = $this->get($id);
        $placement->changeTerms($terms, $this->clock->now());

        return $this->store($placement);
    }

    public function disable(int $id): Placement
    {
        $placement = $this->get($id);
        $placement->disable($this->clock->now());

        return $this->store($placement);
    }

    public function enable(int $id): Placement
    {
        $placement = $this->get($id);
        $placement->enable($this->clock->now());

        return $this->store($placement);
    }

    public function get(int $id): Placement
    {
        return $this->placements->findById($id) ?? throw new NotFound('Placement', $id);
    }

    /**
     * @return Page<Placement>
     */
    public function list(PageRequest $request, ?int $serverId, ?int $groupId, ?PlacementStatus $status): Page
    {
        return $this->placements->paginate($request, $serverId, $groupId, $status);
    }

    private function store(Placement $placement): Placement
    {
        $this->placements->save($placement);
        $this->cache->invalidateTags([CatalogCacheTags::game($placement->group()->game()->id())]);

        return $placement;
    }
}
