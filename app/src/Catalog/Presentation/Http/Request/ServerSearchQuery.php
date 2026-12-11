<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Public\ServerSort;
use App\Shared\Presentation\Http\Request\SearchTerm;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerSearchQuery
{
    /** Query parameters that are not attribute filters. */
    public const array RESERVED = ['page', 'per_page', 'search', 'sort', 'order'];

    /** Case-insensitive substring of the server name. Leading and trailing whitespace is ignored; whitespace only means no search. */
    #[Assert\Length(min: 1, max: 255)]
    public ?string $search;

    public function __construct(
        ?string $search = null,

        #[Assert\Choice(callback: [ServerSort::class, 'values'])]
        public string $sort = 'created_at',

        #[Assert\Choice(choices: ['asc', 'desc'])]
        public string $order = 'desc',
    ) {
        $this->search = SearchTerm::normalize($search);
    }
}
