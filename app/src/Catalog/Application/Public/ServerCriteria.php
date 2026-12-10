<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

final readonly class ServerCriteria
{
    /**
     * @param list<AttributeFilter> $filters combined with AND
     */
    public function __construct(
        public ?string $search,
        public ServerSort $sort,
        public bool $descending,
        public array $filters,
    ) {
    }
}
