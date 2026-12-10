<?php

declare(strict_types=1);

namespace App\Cms\Application\Public\View;

final readonly class PublicPage
{
    public function __construct(
        public string $slug,
        public string $title,
        public string $content,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
