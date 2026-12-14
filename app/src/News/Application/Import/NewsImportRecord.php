<?php

declare(strict_types=1);

namespace App\News\Application\Import;

final readonly class NewsImportRecord
{
    /**
     * @param int|null $newsId the created, updated or skipped news, the news with the same original or the news of the key;
     *                         null only for a news that a dry run would create
     */
    public function __construct(
        public string $key,
        public ?string $sourceUrl,
        public NewsImportOutcome $outcome,
        public ?int $newsId,
    ) {
    }
}
