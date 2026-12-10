<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GameListQuery
{
    public function __construct(
        /** Substring of the slug. */
        #[Assert\Length(min: 1, max: 100)]
        public ?string $search = null,
    ) {
    }
}
