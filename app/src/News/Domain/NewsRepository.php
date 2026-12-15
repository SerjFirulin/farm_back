<?php

declare(strict_types=1);

namespace App\News\Domain;

use App\Catalog\Domain\Model\Game;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface NewsRepository
{
    public function save(News $news): void;

    public function remove(News $news): void;

    public function findById(int $id): ?News;

    public function findByImportKey(string $importKey): ?News;

    /**
     * News of the game of any status published (or, without a publication date, created) since the moment.
     *
     * @return list<News> newest first, at most $limit
     */
    public function findRecentOfGame(Game $game, \DateTimeImmutable $since, int $limit): array;

    /**
     * @return Page<News> newest first
     */
    public function paginate(PageRequest $request, ?NewsStatus $status): Page;

    /**
     * Atomically adds one like to the displayed counter.
     *
     * @return int the new counter value
     */
    public function incrementLikes(News $news): int;
}
