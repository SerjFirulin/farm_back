<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Request;

use App\Seo\Application\Admin\SeoFieldsData;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Presentation\Http\Request\LocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Manual SEO of a page: {"page": "home" | "news" | "game", "game_id": 1 (for "game"), ...fields}.
 * Omitted fields are generated automatically.
 */
final readonly class SeoEntryRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [SeoPageType::class, 'values'])]
        public string $page,

        #[Assert\Positive]
        public ?int $gameId = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $metaTitle = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $metaDescription = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $metaKeywords = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $h1 = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $ogTitle = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $ogDescription = null,

        #[Assert\Positive]
        public ?int $ogImageId = null,

        #[Assert\Url(requireTld: false)]
        #[Assert\Length(max: 2048)]
        public ?string $canonicalUrl = null,

        #[Assert\Choice(choices: SeoFields::ROBOTS)]
        public ?string $robots = null,
    ) {
    }

    public function pageType(): SeoPageType
    {
        return SeoPageType::from($this->page);
    }

    public function toData(): SeoFieldsData
    {
        return new SeoFieldsData(
            $this->metaTitle?->toLocalizedText(),
            $this->metaDescription?->toLocalizedText(),
            $this->metaKeywords?->toLocalizedText(),
            $this->h1?->toLocalizedText(),
            $this->ogTitle?->toLocalizedText(),
            $this->ogDescription?->toLocalizedText(),
            $this->ogImageId,
            $this->canonicalUrl,
            $this->robots,
        );
    }
}
