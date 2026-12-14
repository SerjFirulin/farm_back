<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Request;

final readonly class PublicNewsListQuery
{
    public function __construct(
        /** Slug of a game: only its news. 404 when the game is missing, switched off or the slug is malformed. */
        public ?string $game = null,
    ) {
    }
}
