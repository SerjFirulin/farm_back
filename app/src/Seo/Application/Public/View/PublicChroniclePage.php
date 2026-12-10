<?php

declare(strict_types=1);

namespace App\Seo\Application\Public\View;

use App\Catalog\Application\Public\View\PublicGame;

/**
 * A chronicle page in one language. The text is plain, not HTML; paragraphs are separated by an empty line.
 * The heading is null when there is no text.
 */
final readonly class PublicChroniclePage
{
    public function __construct(
        public PublicGame $game,
        public string $code,
        public string $name,
        public int $serversCount,
        public ?string $textTitle,
        public ?string $text,
    ) {
    }
}
