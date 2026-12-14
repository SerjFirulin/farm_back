<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Response;

use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoPageType;

/**
 * Manual SEO values with all translations; null fields are generated on the site.
 */
final readonly class SeoEntryView
{
    /**
     * @param array<string, string>|null $metaTitle
     * @param array<string, string>|null $metaDescription
     * @param array<string, string>|null $metaKeywords
     * @param array<string, string>|null $h1
     * @param string|null                $rateGroup       only for rate group pages
     * @param array<string, string>|null $textTitle       only for chronicle, rate group and openings pages
     * @param array<string, string>|null $text            only for chronicle, rate group and openings pages; plain text, not HTML
     * @param array<string, string>|null $ogTitle
     * @param array<string, string>|null $ogDescription
     */
    public function __construct(
        public int $id,
        public SeoPageType $page,
        public ?int $gameId,
        public ?string $chronicle,
        public ?string $rateGroup,
        public ?array $metaTitle,
        public ?array $metaDescription,
        public ?array $metaKeywords,
        public ?array $h1,
        public ?array $textTitle,
        public ?array $text,
        public ?array $ogTitle,
        public ?array $ogDescription,
        public ?MediaReference $ogImage,
        public ?string $canonicalUrl,
        public ?string $robots,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromEntry(SeoEntry $entry, MediaUrls $media): self
    {
        $fields = $entry->fields();

        return new self(
            $entry->id(),
            $entry->pageType(),
            $entry->game()?->id(),
            $entry->chronicle(),
            $entry->rateGroup(),
            $fields->metaTitle?->toArray(),
            $fields->metaDescription?->toArray(),
            $fields->metaKeywords?->toArray(),
            $fields->h1?->toArray(),
            $fields->textTitle?->toArray(),
            $fields->text?->toArray(),
            $fields->ogTitle?->toArray(),
            $fields->ogDescription?->toArray(),
            MediaReference::of($fields->ogImage, $media),
            $fields->canonicalUrl,
            $fields->robots,
            $entry->updatedAt(),
        );
    }
}
