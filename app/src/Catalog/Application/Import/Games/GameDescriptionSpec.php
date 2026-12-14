<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Shared\Domain\LocalizedText;

/**
 * Description of the game page: the content block "seo_game_…" with plain text in Russian and English.
 */
final readonly class GameDescriptionSpec
{
    public function __construct(
        public ?LocalizedText $title,
        public LocalizedText $content,
    ) {
    }
}
