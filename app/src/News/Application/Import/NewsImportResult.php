<?php

declare(strict_types=1);

namespace App\News\Application\Import;

final readonly class NewsImportResult
{
    /**
     * @param list<NewsImportRecord> $records in the order of the file
     * @param list<string>           $errors  nothing is written when the list is not empty
     */
    public function __construct(
        public array $records,
        public array $errors,
    ) {
    }

    public function count(NewsImportOutcome $outcome): int
    {
        return \count(array_filter($this->records, static fn (NewsImportRecord $record): bool => $outcome === $record->outcome));
    }

    /**
     * Records that were neither created nor updated: the "skipped" counter of the text output, as before T-140.
     */
    public function notWritten(): int
    {
        return \count($this->records) - $this->count(NewsImportOutcome::Created) - $this->count(NewsImportOutcome::Updated);
    }
}
