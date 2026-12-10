<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GameFilterQuery
{
    public function __construct(
        #[Assert\Positive]
        public ?int $gameId = null,
    ) {
    }
}
