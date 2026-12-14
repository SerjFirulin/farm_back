<?php

declare(strict_types=1);

namespace App\News\Application\Public;

use App\Catalog\Domain\Model\Game;
use App\News\Domain\Model\News;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

/**
 * News is public when its status is "published" and published_at <= now.
 */
interface PublicNewsQueries
{
    /**
     * @param Game|null $game only the news of this game; all news when null
     *
     * @return Page<News> newest publication first
     */
    public function published(\DateTimeImmutable $now, PageRequest $request, ?Game $game = null): Page;

    /**
     * Latest change among the published news of the game; null when the game has no published news.
     */
    public function lastPublishedChange(Game $game, \DateTimeImmutable $now): ?\DateTimeImmutable;

    public function findPublished(int $id, \DateTimeImmutable $now): ?News;

    /**
     * @return list<array{id: int, updatedAt: \DateTimeImmutable, title: LocalizedText, content: LocalizedText}> all published news, newest publication first
     */
    public function publishedForSitemap(\DateTimeImmutable $now): array;

    /**
     * Nearest scheduled publication after $now.
     */
    public function nextPublication(\DateTimeImmutable $now): ?\DateTimeImmutable;
}
