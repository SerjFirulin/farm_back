<?php

declare(strict_types=1);

namespace App\News\Application\Import;

use App\News\Domain\Model\NewsContent;
use App\News\Domain\Model\NewsSeo;

/**
 * One checked record of the news data file.
 */
final readonly class NewsImportEntry
{
    public function __construct(
        public string $key,
        public \DateTimeImmutable $publishedAt,
        public ?string $gameSlug,
        public ?string $sourceUrl,
        public NewsContent $content,
        public NewsSeo $seo,
    ) {
    }
}
