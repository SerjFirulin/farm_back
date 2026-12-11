<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use App\Shared\Domain\Pagination\PageRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PaginationQuery
{
    /**
     * Upper bound of `page`. Keeps (page - 1) * per_page far from the integer and SQL OFFSET limits:
     * 100 000 pages of 100 rows is 10 million rows, well above any list in the product.
     */
    public const int MAX_PAGE = 100000;

    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_PAGE)]
        public int $page = 1,

        #[Assert\Range(min: 1, max: PageRequest::MAX_PER_PAGE)]
        public int $perPage = 20,
    ) {
    }

    public function toPageRequest(): PageRequest
    {
        return new PageRequest($this->page, $this->perPage);
    }
}
