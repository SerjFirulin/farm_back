<?php

declare(strict_types=1);

namespace App\Cms\Application\Public\View;

final readonly class PublicPage
{
    public function __construct(
        public string $slug,
        public string $title,
        /** Plain text or HTML without scripts and other unsafe markup; HTML when it matches /<[a-z][\s\S]*>/i. */
        public string $content,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
