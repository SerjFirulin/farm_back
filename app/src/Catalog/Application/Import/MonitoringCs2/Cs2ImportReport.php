<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * Outcome of one run. "added" are servers written in the execute mode or, in the preview, servers that would be written.
 * The report has no personal data: the source gives only data of game servers.
 */
final readonly class Cs2ImportReport
{
    public const string SOURCE = 'https://monitoringcs2.com/api/servers';

    /**
     * @param list<Cs2ImportItem>                                                         $added
     * @param list<array{record: Cs2ServerRecord, reason: Cs2SkipReason, serverId: ?int}> $skipped     serverId — the catalog server found as the duplicate
     * @param list<string>                                                                $invalid     source ids (or "#N") of servers with wrong data
     * @param array<string, list<string>>                                                 $newOptions  field key => option values added to the template
     * @param list<string>                                                                $warnings
     * @param array<string, int>                                                          $serverIds   source id => id of the server created by this run
     * @param Cs2GroupBlock|null                                                          $blocked     set when a guarded run added nothing because of the group; the source was not requested
     * @param list<string>                                                                $sourceOrder source ids (or "#N") of the answer in the order of the rating
     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public int $limit,
        public int $received,
        public array $added,
        public array $skipped,
        public array $invalid,
        public array $newOptions,
        public array $warnings,
        public array $serverIds = [],
        public ?Cs2GroupBlock $blocked = null,
        public array $sourceOrder = [],
    ) {
    }

    /**
     * @return array<string, int> reason code => number of skipped servers, invalid ones included
     */
    public function skippedByReason(): array
    {
        $counts = [] === $this->invalid ? [] : [Cs2SkipReason::InvalidData->value => \count($this->invalid)];
        foreach ($this->skipped as $item) {
            $counts[$item['reason']->value] = ($counts[$item['reason']->value] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->executed ? 'execute' : 'preview',
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'source' => self::SOURCE,
            'limit' => $this->limit,
            'received' => $this->received,
            'added' => \count($this->added),
            'skipped' => \count($this->skipped) + \count($this->invalid),
            'skipped_by_reason' => $this->skippedByReason(),
            'new_options' => $this->newOptions,
            'warnings' => $this->warnings,
            'added_servers' => array_map(static fn (Cs2ImportItem $item): array => [
                'source_id' => $item->record->sourceId,
                'name' => $item->record->name,
                'address' => $item->record->address,
                'mode' => $item->modes,
                'country' => $item->country,
                'slots' => $item->record->slots,
            ], $this->added),
            'skipped_servers' => [
                ...array_map(static fn (array $item): array => [
                    'source_id' => $item['record']->sourceId,
                    'name' => $item['record']->name,
                    'address' => $item['record']->address,
                    'reason' => $item['reason']->value,
                ], $this->skipped),
                ...array_map(static fn (string $id): array => ['source_id' => $id, 'reason' => Cs2SkipReason::InvalidData->value], $this->invalid),
            ],
        ];
    }
}
