<?php

declare(strict_types=1);

namespace App\Seo\Application\Public\View;

/**
 * Ready-to-render SEO of a page in one language; manual values with generated fallbacks.
 */
final readonly class PublicSeo
{
    /**
     * @param list<array{hreflang: string, url: string}> $alternates hreflang links incl. "x-default"; empty without site URL
     */
    public function __construct(
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $metaKeywords,
        public ?string $h1,
        public ?string $canonicalUrl,
        public string $robots,
        public ?string $ogTitle,
        public ?string $ogDescription,
        public ?string $ogImageUrl,
        public array $alternates,
    ) {
    }
}
