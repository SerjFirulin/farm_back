<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Shared\Presentation\Http\Request\PaginationQuery;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Page of a rate group server list; the page size is fixed.
 */
final readonly class RateGroupServersQuery
{
    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(PaginationQuery::MAX_PAGE)]
        public int $page = 1,
    ) {
    }
}
