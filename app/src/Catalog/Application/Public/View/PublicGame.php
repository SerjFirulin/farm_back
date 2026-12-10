<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

final readonly class PublicGame
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $logoUrl,
    ) {
    }
}
