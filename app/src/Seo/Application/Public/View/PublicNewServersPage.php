<?php

declare(strict_types=1);

namespace App\Seo\Application\Public\View;

use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Application\Public\View\PublicOpeningSection;

/**
 * The openings page in one language (T-122): servers by section for the Moscow date "today" (Y-m-d), all four
 * sections in page order, and the text under them. The text is plain, not HTML; the heading is null when there is no text.
 */
final readonly class PublicNewServersPage
{
    /**
     * @param list<PublicOpeningSection> $sections today, next_7_days, later, recently_opened
     */
    public function __construct(
        public PublicGame $game,
        public string $today,
        public int $serversCount,
        public array $sections,
        public ?string $textTitle,
        public ?string $text,
    ) {
    }
}
