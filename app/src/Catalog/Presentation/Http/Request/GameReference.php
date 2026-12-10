<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The game of a new record: {"game_id": 1}. Read from the same body as the record fields; the game cannot be changed later.
 */
final readonly class GameReference
{
    public function __construct(
        #[Assert\Positive]
        public int $gameId,
    ) {
    }
}
