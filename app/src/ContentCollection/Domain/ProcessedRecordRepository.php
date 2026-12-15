<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\ProcessedRecord;

interface ProcessedRecordRepository
{
    /**
     * @param list<string> $sourceUrls
     *
     * @return array<string, ProcessedRecord> source address => record of the section
     */
    public function findBySection(string $section, array $sourceUrls): array;

    public function save(ProcessedRecord $record): void;
}
