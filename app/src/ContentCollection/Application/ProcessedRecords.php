<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\ItemOutcome;
use App\ContentCollection\Domain\Model\ProcessedRecord;
use App\ContentCollection\Domain\ProcessedRecordRepository;
use Psr\Clock\ClockInterface;

/**
 * The journal of source records handled by sections (T-166, document analyst, 2.2). A dry run reads it and never writes.
 */
final readonly class ProcessedRecords
{
    public function __construct(
        private ProcessedRecordRepository $records,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<string> $sourceUrls
     *
     * @return array<string, ProcessedRecord> source address => record of the section
     */
    public function of(string $section, array $sourceUrls): array
    {
        return $this->records->findBySection($section, $sourceUrls);
    }

    /**
     * Records of the section with this outcome since 00:00 Moscow time today, by game.
     *
     * @return array<string, int> game => number of records
     */
    public function countTodayByGame(string $section, ItemOutcome $outcome): array
    {
        $now = $this->clock->now();
        $dayStart = $now->setTimezone(new \DateTimeZone(CollectionSchedule::TIMEZONE))->setTime(0, 0)->setTimezone($now->getTimezone());

        return $this->records->countByGameSince($section, $outcome, $dayStart);
    }

    /**
     * Changes the record of the address (creating it on the first time) and stores it at once.
     *
     * @param \Closure(ProcessedRecord, \DateTimeImmutable): void $change
     */
    public function write(SectionContext $context, string $section, string $sourceUrl, string $game, \Closure $change): ProcessedRecord
    {
        if ($context->dryRun) {
            throw new \LogicException('A dry run does not change the journal of handled records.');
        }

        $now = $this->clock->now();
        $record = $this->records->findBySection($section, [$sourceUrl])[$sourceUrl] ?? new ProcessedRecord($section, $sourceUrl, $game, $now);
        $change($record, $now);
        $this->records->save($record);

        return $record;
    }
}
