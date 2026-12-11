<?php

declare(strict_types=1);

namespace App\Cms\Domain;

use App\Cms\Domain\Model\Page;
use App\Cms\Domain\Model\PageStatus;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page as ResultPage;
use App\Shared\Domain\Pagination\PageRequest;

interface PageRepository
{
    /**
     * @throws DomainConflict when the slug is taken
     */
    public function save(Page $page): void;

    public function remove(Page $page): void;

    public function findById(int $id): ?Page;

    public function findPublishedBySlug(string $slug): ?Page;

    /**
     * @return list<Page> published pages in creation order
     */
    public function published(): array;

    /**
     * @return ResultPage<Page> newest first
     */
    public function paginate(PageRequest $request, ?PageStatus $status): ResultPage;
}
