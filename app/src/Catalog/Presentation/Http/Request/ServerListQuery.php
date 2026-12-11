<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Shared\Presentation\Http\Request\SearchTerm;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerListQuery
{
    /** Case-insensitive substring of the server name. */
    #[Assert\Length(min: 1, max: 255)]
    public ?string $search;

    public function __construct(
        #[Assert\Positive]
        public ?int $gameId = null,

        ?string $search = null,
    ) {
        $this->search = SearchTerm::normalize($search);
    }
}
