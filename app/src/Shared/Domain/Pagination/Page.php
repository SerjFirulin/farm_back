<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

/**
 * @template T
 */
final readonly class Page
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public PageRequest $request,
    ) {
    }
}
