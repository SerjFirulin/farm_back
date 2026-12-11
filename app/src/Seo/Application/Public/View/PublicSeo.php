<?php

declare(strict_types=1);

namespace App\Seo\Application\Public\View;

/**
 * Ready-to-render SEO of a page in one language; manual values with generated fallbacks.
 */
final readonly class PublicSeo
{
    /**
     * @param int|null                                   $ogImageWidth       pixels; null exactly when there is no image
     * @param int|null                                   $ogImageHeight      pixels; null exactly when there is no image
     * @param string|null                                $siteName           site name in the requested language, else the main one
     * @param string                                     $ogLocale           Open Graph locale of the requested language, e.g. "en_US"
     * @param list<string>                               $ogLocaleAlternates Open Graph locales of the other languages in $alternates
     * @param list<array{hreflang: string, url: string}> $alternates         hreflang links incl. "x-default"; empty without site URL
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
        public ?int $ogImageWidth,
        public ?int $ogImageHeight,
        public ?string $siteName,
        public string $ogLocale,
        public array $ogLocaleAlternates,
        public array $alternates,
    ) {
    }
}
