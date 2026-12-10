<?php

declare(strict_types=1);

namespace App\Cms\Application\Admin;

use App\Cms\Domain\Model\PageStatus;
use App\Shared\Domain\LocalizedText;

final readonly class PageData
{
    public function __construct(
        public string $slug,
        public LocalizedText $title,
        public LocalizedText $content,
        public PageStatus $status,
    ) {
    }
}
