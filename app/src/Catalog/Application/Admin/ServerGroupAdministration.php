<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class ServerGroupAdministration
{
    public function __construct(
        private ServerGroupRepository $groups,
        private GameAdministration $games,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(int $gameId, ServerGroupData $data): ServerGroup
    {
        $group = new ServerGroup(
            $this->games->get($gameId),
            $data->code,
            $data->title,
            $data->position,
            $data->active,
            $data->serversLimit,
            $data->sortMode,
            $data->displayMode,
            $this->clock->now(),
        );
        $this->groups->save($group);
        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);

        return $group;
    }

    public function update(int $id, ServerGroupData $data): ServerGroup
    {
        $group = $this->get($id);
        $group->update($data->code, $data->title, $data->position, $data->active, $data->serversLimit, $data->sortMode, $data->displayMode, $this->clock->now());
        $this->groups->save($group);
        $this->cache->invalidateTags([CatalogCacheTags::game($group->game()->id())]);

        return $group;
    }

    public function delete(int $id): void
    {
        $group = $this->get($id);
        $gameId = $group->game()->id();
        $this->groups->remove($group);
        $this->cache->invalidateTags([CatalogCacheTags::game($gameId)]);
    }

    public function get(int $id): ServerGroup
    {
        return $this->groups->findById($id) ?? throw new NotFound('Server group', $id);
    }

    /**
     * @return Page<ServerGroup>
     */
    public function list(PageRequest $request, ?int $gameId): Page
    {
        return $this->groups->paginate($request, $gameId);
    }
}
