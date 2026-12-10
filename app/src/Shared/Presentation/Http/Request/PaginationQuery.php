<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

use App\Shared\Domain\Pagination\PageRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PaginationQuery
{
    public function __construct(
        #[Assert\Positive]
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
