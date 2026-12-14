<?php

declare(strict_types=1);

namespace App\Cms\Domain;

use App\Cms\Domain\Model\ContentBlock;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface ContentBlockRepository
{
    /**
     * @throws DomainConflict when the code is taken
     */
    public function save(ContentBlock $block): void;

    public function remove(ContentBlock $block): void;

    public function findById(int $id): ?ContentBlock;

    public function findByCode(string $code): ?ContentBlock;

    /**
     * @return list<ContentBlock> active blocks ordered by position, then code
     */
    public function active(): array;

    /**
     * @return Page<ContentBlock> ordered by position, then code
     */
    public function paginate(PageRequest $request): Page;
}
