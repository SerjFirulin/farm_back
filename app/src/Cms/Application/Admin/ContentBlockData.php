<?php

declare(strict_types=1);

namespace App\Cms\Application\Admin;

use App\Shared\Domain\LocalizedText;

final readonly class ContentBlockData
{
    public function __construct(
        public string $code,
        public ?LocalizedText $title,
        public ?LocalizedText $content,
        public ?int $imageId,
        public int $position,
        public bool $active,
    ) {
    }
}
