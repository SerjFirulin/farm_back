<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Request;

use App\Catalog\Domain\Model\AttributeOption;
use App\Seo\Application\Admin\SeoFieldsData;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Shared\Presentation\Http\Request\LocalizedTextRequest;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use App\Shared\Presentation\Http\Request\SummaryLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Manual SEO of a page: {"page": "home" | "news" | "game" | "chronicle" | "rate_group" | "new_servers",
 * "game_id": 1 (for "game", "chronicle", "rate_group" and "new_servers"), "chronicle": "interlude" (for "chronicle"),
 * "rate_group": "x1" (for "rate_group"), ...fields}. Omitted fields are generated automatically.
 * "text_title" and "text" are only for "chronicle", "rate_group" and "new_servers": a heading and a plain text (not HTML),
 * never generated. The rate group and openings pages exist only for Lineage 2.
 */
final readonly class SeoEntryRequest
{
    private const string RATE_GROUP_FORMAT = '[a-z0-9]+(?:-[a-z0-9]+)*';
    private const string RATE_GROUP_PATTERN = '/^'.self::RATE_GROUP_FORMAT.'$/D';

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [SeoPageType::class, 'values'])]
        public string $page,

        #[Assert\Positive]
        public ?int $gameId = null,

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $metaTitle = null,

        #[Assert\Valid]
        public ?SummaryLocalizedTextRequest $metaDescription = null,

        #[Assert\Valid]
        public ?SummaryLocalizedTextRequest $metaKeywords = null,

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $h1 = null,

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $ogTitle = null,

        #[Assert\Valid]
        public ?SummaryLocalizedTextRequest $ogDescription = null,

        #[Assert\Positive]
        public ?int $ogImageId = null,

        #[Assert\Url(requireTld: false)]
        #[Assert\Length(max: 2048)]
        public ?string $canonicalUrl = null,

        #[Assert\Choice(choices: SeoFields::ROBOTS)]
        public ?string $robots = null,

        #[Assert\Length(max: SeoEntry::MAX_CHRONICLE_LENGTH)]
        // The D modifier hides the pattern from the API description, so the HTML pattern is given explicitly.
        #[Assert\Regex(AttributeOption::VALUE_PATTERN, htmlPattern: AttributeOption::VALUE_FORMAT)]
        public ?string $chronicle = null,

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $textTitle = null,

        #[Assert\Valid]
        public ?LocalizedTextRequest $text = null,

        #[Assert\Length(max: SeoEntry::MAX_RATE_GROUP_LENGTH)]
        #[Assert\Regex(self::RATE_GROUP_PATTERN, htmlPattern: self::RATE_GROUP_FORMAT)]
        public ?string $rateGroup = null,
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
            $this->textTitle?->toLocalizedText(),
            $this->text?->toLocalizedText(),
        );
    }
}
