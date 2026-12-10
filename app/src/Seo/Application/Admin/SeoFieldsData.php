<?php

declare(strict_types=1);

namespace App\Seo\Application\Admin;

use App\Shared\Domain\LocalizedText;

final readonly class SeoFieldsData
{
    public function __construct(
        public ?LocalizedText $metaTitle,
        public ?LocalizedText $metaDescription,
        public ?LocalizedText $metaKeywords,
        public ?LocalizedText $h1,
        public ?LocalizedText $ogTitle,
        public ?LocalizedText $ogDescription,
        public ?int $ogImageId,
        public ?string $canonicalUrl,
        public ?string $robots,
        public ?LocalizedText $textTitle,
        public ?LocalizedText $text,
    ) {
    }
}
