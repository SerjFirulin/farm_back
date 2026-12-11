<?php

declare(strict_types=1);

namespace App\News\Application\Admin;

use App\Catalog\Application\Admin\GameAdministration;
use App\Catalog\Domain\Model\Game;
use App\Media\Application\MediaLibrary;
use App\News\Application\NewsCacheTags;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\News\Domain\NewsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class NewsAdministration
{
    public function __construct(
        private NewsRepository $news,
        private MediaLibrary $media,
        private GameAdministration $games,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function create(NewsData $data): News
    {
        $game = $this->game($data->gameId);
        $now = $this->clock->now();
        $news = new News($data->content, $data->seo, $data->status, $data->publishedAt, $data->likesCount, $game, $data->sourceUrl, $now);
        $news->changeImage($this->media->find($data->imageId), $now);
        $this->news->save($news);
        $this->cache->invalidateTags([NewsCacheTags::NEWS]);

        return $news;
    }

    public function update(int $id, NewsData $data): News
    {
        $news = $this->get($id);
        $game = $this->game($data->gameId);
        $now = $this->clock->now();
        $news->update($data->content, $data->seo, $data->status, $data->publishedAt, $data->likesCount, $game, $data->sourceUrl, $now);
        $news->changeImage($this->media->find($data->imageId), $now);
        $this->news->save($news);
        $this->cache->invalidateTags([NewsCacheTags::NEWS]);

        return $news;
    }

    /**
     * Likes of the news are deleted with it; its image stays in the media library.
     */
    public function delete(int $id): void
    {
        $this->news->remove($this->get($id));
        $this->cache->invalidateTags([NewsCacheTags::NEWS]);
    }

    public function get(int $id): News
    {
        return $this->news->findById($id) ?? throw new NotFound('News', $id);
    }

    private function game(?int $gameId): ?Game
    {
        return null === $gameId ? null : $this->games->get($gameId);
    }

    /**
     * @return Page<News>
     */
    public function list(PageRequest $request, ?NewsStatus $status): Page
    {
        return $this->news->paginate($request, $status);
    }
}
