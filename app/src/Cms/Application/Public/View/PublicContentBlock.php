<?php

declare(strict_types=1);

namespace App\Cms\Application\Public\View;

final readonly class PublicContentBlock
{
    public function __construct(
        public string $code,
        public ?string $title,
        public ?string $content,
        public ?string $imageUrl,
        public int $position,
    ) {
    }
}
