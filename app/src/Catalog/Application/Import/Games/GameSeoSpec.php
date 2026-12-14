<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Shared\Domain\LocalizedText;

/**
 * SEO of the game page from the data file. Only these four fields are written; other manual SEO fields are kept.
 */
final readonly class GameSeoSpec
{
    public function __construct(
        public LocalizedText $metaTitle,
        public LocalizedText $metaDescription,
        public ?LocalizedText $metaKeywords,
        public ?LocalizedText $h1,
    ) {
    }
}
