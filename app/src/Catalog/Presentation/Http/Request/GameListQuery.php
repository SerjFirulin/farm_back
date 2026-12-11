<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use App\Shared\Presentation\Http\Request\SearchTerm;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GameListQuery
{
    /** Substring of the slug. */
    #[Assert\Length(min: 1, max: 100)]
    public ?string $search;

    public function __construct(
        ?string $search = null,
    ) {
        $this->search = SearchTerm::normalize($search);
    }
}
