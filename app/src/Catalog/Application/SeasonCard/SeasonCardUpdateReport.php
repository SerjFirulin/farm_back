<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

final readonly class SeasonCardUpdateReport
{
    /**
     * @param list<SeasonCardResult> $cards  in the order of the file
     * @param list<string>           $errors nothing is written when the list is not empty
     */
    public function __construct(
        public array $cards,
        public array $errors,
    ) {
    }
}
