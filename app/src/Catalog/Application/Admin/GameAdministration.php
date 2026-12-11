<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Media\Application\MediaLibrary;
use App\News\Application\NewsCacheTags;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class GameAdministration
{
    public function __construct(
        private GameRepository $games,
        private MediaLibrary $media,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(GameData $data): Game
    {
        $now = $this->clock->now();
        $game = new Game($data->slug, $data->name, $data->position, $data->active, $now);
        $game->changeLogo($this->media->find($data->logoId), $now);
        $this->games->save($game);
        $this->cache->invalidateTags([CatalogCacheTags::GAMES]);

        return $game;
    }

    public function update(int $id, GameData $data): Game
    {
        $game = $this->get($id);
        $now = $this->clock->now();
        $game->update($data->slug, $data->name, $data->position, $data->active, $now);
        $game->changeLogo($this->media->find($data->logoId), $now);
        $this->games->save($game);
        $this->cache->invalidateTags([CatalogCacheTags::GAMES, CatalogCacheTags::game($id), NewsCacheTags::NEWS]);

        return $game;
    }

    public function delete(int $id): void
    {
        $this->games->remove($this->get($id));
        $this->cache->invalidateTags([CatalogCacheTags::GAMES, CatalogCacheTags::game($id), NewsCacheTags::NEWS]);
    }

    public function get(int $id): Game
    {
        return $this->games->findById($id) ?? throw new NotFound('Game', $id);
    }

    /**
     * @return Page<Game>
     */
    public function list(PageRequest $request, ?string $search): Page
    {
        return $this->games->paginate($request, $search);
    }
}
