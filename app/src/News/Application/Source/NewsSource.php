<?php

declare(strict_types=1);

namespace App\News\Application\Source;

use App\News\Domain\Model\NewsStatus;

/**
 * A news of any status that links to its original.
 */
final readonly class NewsSource
{
    public function __construct(
        public int $id,
        public string $sourceUrl,
        public ?string $gameSlug,
        public NewsStatus $status,
        public ?\DateTimeImmutable $publishedAt,
    ) {
    }
}
