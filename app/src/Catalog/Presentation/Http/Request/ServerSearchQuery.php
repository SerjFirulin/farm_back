<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Catalog\Application\Public\ServerSort;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerSearchQuery
{
    /** Query parameters that are not attribute filters. */
    public const array RESERVED = ['page', 'per_page', 'search', 'sort', 'order'];

    public function __construct(
        /** Case-insensitive substring of the server name. */
        #[Assert\Length(min: 1, max: 255)]
        public ?string $search = null,

        #[Assert\Choice(callback: [ServerSort::class, 'values'])]
        public string $sort = 'created_at',

        #[Assert\Choice(choices: ['asc', 'desc'])]
        public string $order = 'desc',
    ) {
    }
}
