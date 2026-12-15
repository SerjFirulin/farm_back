<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\ItemOutcome;
use App\ContentCollection\Domain\Model\ProcessedRecord;

interface ProcessedRecordRepository
{
    /**
     * @param list<string> $sourceUrls
     *
     * @return array<string, ProcessedRecord> source address => record of the section
     */
    public function findBySection(string $section, array $sourceUrls): array;

    /**
     * Records of the section that got this outcome since the moment, by game.
     *
     * @return array<string, int> game => number of records
     */
    public function countByGameSince(string $section, ItemOutcome $outcome, \DateTimeImmutable $since): array;

    public function save(ProcessedRecord $record): void;
}
