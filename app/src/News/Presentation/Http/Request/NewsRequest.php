<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Request;

use App\News\Application\Admin\NewsData;
use App\News\Application\NewsSourceUrl;
use App\News\Domain\Model\NewsContent;
use App\News\Domain\Model\NewsSeo;
use App\News\Domain\Model\NewsStatus;
use App\Shared\Presentation\Http\Request\LocalizedTextRequest;
use App\Shared\Presentation\Http\Request\LongLocalizedTextRequest;
use App\Shared\Presentation\Http\Serializer\ExistingDateDenormalizer;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewsRequest
{
    public function __construct(
        #[Assert\Valid]
        public LocalizedTextRequest $title,

        #[Assert\Valid]
        public LongLocalizedTextRequest $content,

        #[Assert\NotBlank]
        #[Assert\Choice(callback: [NewsStatus::class, 'values'])]
        public string $status,

        #[Assert\Valid]
        public ?LocalizedTextRequest $shortDescription = null,

        /**
         * For "published": empty means now, a future date schedules the publication.
         *
         * Rejected with 422 validation_failed (field published_at): a date that does not exist, such as 2026-02-31
         * or month 13; a time zone offset that does not exist, with hours above 23 or minutes above 59, such as
         * +25:00 or +03:60; a time zone offset with seconds, such as +03:00:00; a text that cannot be read as a date,
         * such as abc or 2026-13-01.
         */
        // A null format opts in to the loose parser explicitly: the form sends milliseconds (.000Z), and a date
        // without an offset is accepted as UTC. Without it Symfony 8.1 deprecates them and 9.0 rejects them (T-144).
        #[Context(denormalizationContext: [ExistingDateDenormalizer::CONTEXT_KEY => true, DateTimeNormalizer::FORMAT_KEY => null])]
        public ?\DateTimeImmutable $publishedAt = null,

        #[Assert\PositiveOrZero]
        public int $likesCount = 0,

        /** Uploaded image id; null removes the image. */
        #[Assert\Positive]
        public ?int $imageId = null,

        /** Game of the news; null means the news is not about a catalog game. */
        #[Assert\Positive]
        public ?int $gameId = null,

        /** Link to the original, http or https; empty means none. */
        #[NewsSourceUrl]
        public ?string $sourceUrl = null,

        /** Manual SEO title; an empty language is generated on the site. */
        #[Assert\Valid]
        public ?NewsSeoTitleRequest $metaTitle = null,

        /** Manual SEO description; an empty language is generated on the site. */
        #[Assert\Valid]
        public ?NewsSeoTextRequest $metaDescription = null,

        /** Manual SEO keywords, comma-separated; an empty language is generated on the site. */
        #[Assert\Valid]
        public ?NewsSeoTextRequest $metaKeywords = null,
    ) {
    }

    public function toData(): NewsData
    {
        return new NewsData(
            new NewsContent($this->title->toLocalizedText(), $this->shortDescription?->toLocalizedText(), $this->content->toLocalizedText()),
            new NewsSeo($this->metaTitle?->toLocalizedText(), $this->metaDescription?->toLocalizedText(), $this->metaKeywords?->toLocalizedText()),
            NewsStatus::from($this->status),
            $this->publishedAt,
            $this->likesCount,
            $this->imageId,
            $this->gameId,
            '' === $this->sourceUrl ? null : $this->sourceUrl,
        );
    }
}
