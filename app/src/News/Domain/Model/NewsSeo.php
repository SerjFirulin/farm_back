<?php

declare(strict_types=1);

namespace App\News\Domain\Model;

use App\Shared\Domain\LocalizedText;

/**
 * SEO of a news item set manually. Every field and every language is optional: a missing value is generated
 * on the site, a value in one language is never shown in another.
 */
final readonly class NewsSeo
{
    public function __construct(
        public ?LocalizedText $metaTitle,
        public ?LocalizedText $metaDescription,
        public ?LocalizedText $metaKeywords,
    ) {
    }
}
