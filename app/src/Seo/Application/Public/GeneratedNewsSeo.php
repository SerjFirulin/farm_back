<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

final readonly class GeneratedNewsSeo
{
    public function __construct(
        public string $title,
        public string $description,
        public string $keywords,
    ) {
    }
}
