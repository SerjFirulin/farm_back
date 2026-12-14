<?php

declare(strict_types=1);

namespace App\Seo\Application;

use App\Shared\Domain\LocalizedText;

/**
 * Default SEO texts of a rate group page or the openings page in both languages (T-122).
 */
final readonly class LandingPageTexts
{
    public function __construct(
        public LocalizedText $metaTitle,
        public LocalizedText $metaDescription,
        public LocalizedText $h1,
        public LocalizedText $textTitle,
        public LocalizedText $text,
    ) {
    }
}
