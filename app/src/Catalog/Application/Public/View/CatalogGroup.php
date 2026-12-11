<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

use App\Catalog\Domain\Model\ServerGroupDisplayMode;

final readonly class CatalogGroup
{
    /**
     * @param list<CatalogEntry> $servers premium by position, then standard by the sort mode of the group
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $title,
        public ServerGroupDisplayMode $displayMode,
        public array $servers,
    ) {
    }
}
