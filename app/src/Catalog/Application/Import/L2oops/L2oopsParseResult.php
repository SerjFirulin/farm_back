<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

final readonly class L2oopsParseResult
{
    /**
     * @param list<L2oopsServerRecord> $records      unique announcements, in the order of the page
     * @param int                      $cardCount    all cards of the page, including repeats of one announcement in several sections
     * @param list<string>             $invalidCards texts of cards that could not be read
     */
    public function __construct(
        public array $records,
        public int $cardCount,
        public array $invalidCards,
    ) {
    }
}
