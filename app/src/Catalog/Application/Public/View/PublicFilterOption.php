<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

final readonly class PublicFilterOption
{
    public function __construct(
        public string $value,
        public string $label,
        /** Code of the rate group page /games/{slug}/rates/{code} the value belongs to (T-160): x1, x2-x10, x11-x100, x101-x9999 or x10k-plus. Only for options of the "rates" filter of a game with rate group pages and a standard value (x1, x50, x15k); otherwise null. */
        public ?string $rateGroup,
    ) {
    }
}
