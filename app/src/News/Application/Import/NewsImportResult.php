<?php

declare(strict_types=1);

namespace App\News\Application\Import;

final readonly class NewsImportResult
{
    /**
     * @param list<string> $errors nothing is written when the list is not empty
     */
    public function __construct(
        public int $created,
        public int $updated,
        public int $skipped,
        public array $errors,
    ) {
    }
}
