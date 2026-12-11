<?php

declare(strict_types=1);

namespace App\News\Application\Admin;

use App\News\Domain\Model\NewsContent;
use App\News\Domain\Model\NewsSeo;
use App\News\Domain\Model\NewsStatus;

final readonly class NewsData
{
    public function __construct(
        public NewsContent $content,
        public NewsSeo $seo,
        public NewsStatus $status,
        public ?\DateTimeImmutable $publishedAt,
        public int $likesCount,
        public ?int $imageId,
        public ?int $gameId,
        public ?string $sourceUrl,
    ) {
    }
}
