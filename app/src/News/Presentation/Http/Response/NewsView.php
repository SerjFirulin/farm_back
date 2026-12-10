<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Response;

use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;
use App\News\Domain\Model\News;
use App\News\Domain\Model\NewsStatus;

/**
 * Administration view with all translations. Meta fields hold only manual SEO; null is generated on the site.
 */
final readonly class NewsView
{
    /**
     * @param array<string, string>      $title
     * @param array<string, string>|null $shortDescription
     * @param array<string, string>      $content
     * @param array<string, string>|null $metaTitle
     * @param array<string, string>|null $metaDescription
     * @param array<string, string>|null $metaKeywords
     */
    public function __construct(
        public int $id,
        public array $title,
        public ?array $shortDescription,
        public array $content,
        public NewsStatus $status,
        public ?\DateTimeImmutable $publishedAt,
        public int $likesCount,
        public ?MediaReference $image,
        public ?array $metaTitle,
        public ?array $metaDescription,
        public ?array $metaKeywords,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromNews(News $news, MediaUrls $media): self
    {
        return new self(
            $news->id(),
            $news->title()->toArray(),
            $news->shortDescription()?->toArray(),
            $news->content()->toArray(),
            $news->status(),
            $news->publishedAt(),
            $news->likesCount(),
            MediaReference::of($news->image(), $media),
            $news->seo()->metaTitle?->toArray(),
            $news->seo()->metaDescription?->toArray(),
            $news->seo()->metaKeywords?->toArray(),
            $news->createdAt(),
            $news->updatedAt(),
        );
    }
}
