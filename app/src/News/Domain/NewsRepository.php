<?php

declare(strict_types=1);

namespace App\News\Domain;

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
