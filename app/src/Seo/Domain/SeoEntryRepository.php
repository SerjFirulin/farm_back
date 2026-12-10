<?php

declare(strict_types=1);

namespace App\Seo\Domain;

use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface SeoEntryRepository
{
    public function save(SeoEntry $entry): void;

    public function remove(SeoEntry $entry): void;

    public function findById(int $id): ?SeoEntry;

    public function findByPageKey(string $pageKey): ?SeoEntry;

    /**
     * @return Page<SeoEntry> ordered by page key
     */
    public function paginate(PageRequest $request, ?SeoPageType $pageType): Page;
}
