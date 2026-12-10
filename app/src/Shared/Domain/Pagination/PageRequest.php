<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

final readonly class PageRequest
{
    public const int MAX_PER_PAGE = 100;

    public function __construct(
        public int $page,
        public int $perPage,
    ) {
        if ($page < 1) {
            throw new \InvalidArgumentException('Page must be greater than 0.');
        }

        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new \InvalidArgumentException(\sprintf('Per page must be between 1 and %d.', self::MAX_PER_PAGE));
        }
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
