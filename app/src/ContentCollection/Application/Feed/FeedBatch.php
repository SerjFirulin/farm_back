<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Domain\Model\CollectionWarning;

/**
 * The feeds of a section as read in a run: their records together and a warning for every feed that was not read.
 */
final readonly class FeedBatch
{
    /**
     * @param list<FeedRecord>        $records  records of the feeds that were read, feed after feed
     * @param list<CollectionWarning> $warnings "feed_failed" of the feeds that were not read
     */
    private function __construct(
        public array $records,
        public array $warnings,
        public bool $allFailed,
    ) {
    }

    /**
     * @param list<FeedReadResult> $results
     */
    public static function of(array $results): self
    {
        $records = [];
        $warnings = [];
        $read = 0;

        foreach ($results as $result) {
            $warning = $result->warning();

            if (null !== $warning) {
                $warnings[] = $warning;

                continue;
            }

            ++$read;
            array_push($records, ...$result->records);
        }

        return new self($records, $warnings, [] !== $results && 0 === $read);
    }
}
