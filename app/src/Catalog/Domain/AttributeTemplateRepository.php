<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use App\Catalog\Domain\Model\AttributeTemplate;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface AttributeTemplateRepository
{
    public function save(AttributeTemplate $template): void;

    /**
     * @throws DomainConflict when servers use the template
     */
    public function remove(AttributeTemplate $template): void;

    public function findById(int $id): ?AttributeTemplate;

    /**
     * @return Page<AttributeTemplate> ordered by id
     */
    public function paginate(PageRequest $request, ?int $gameId): Page;
}
