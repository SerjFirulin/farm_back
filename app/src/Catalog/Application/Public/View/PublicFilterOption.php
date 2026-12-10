<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

final readonly class PublicFilterOption
{
    public function __construct(
        public string $value,
        public string $label,
    ) {
    }
}
