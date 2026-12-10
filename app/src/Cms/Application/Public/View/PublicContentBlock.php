<?php

declare(strict_types=1);

namespace App\Cms\Application\Public\View;

final readonly class PublicContentBlock
{
    public function __construct(
        public string $code,
        public ?string $title,
        /** Plain text or HTML without scripts and other unsafe markup; HTML when it matches /<[a-z][\s\S]*>/i. */
        public ?string $content,
        public ?string $imageUrl,
        public int $position,
    ) {
    }
}
