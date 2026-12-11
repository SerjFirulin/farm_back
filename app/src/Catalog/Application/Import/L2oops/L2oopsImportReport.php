<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

/**
 * Outcome of one import run. "added" are servers written in the execute mode or, in the preview, servers that would be written.
 */
final readonly class L2oopsImportReport
{
    /**
     * @param list<L2oopsServerRecord>                                          $added
     * @param list<array{record: L2oopsServerRecord, reason: L2oopsSkipReason}> $skipped
     * @param list<L2oopsGroupWarning>                                          $warnings servers that the site will not show     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public int $cardCount,
        public int $found,
        public array $added,
        public array $skipped,
        public array $warnings = [],
    ) {
    }

    /**
     * @return array<string, int> reason code => number of skipped announcements
     */
    public function skippedByReason(): array
    {
        $counts = [];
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
        $line = static fn (L2oopsServerRecord $r): array => [
            'source_id' => $r->sourceId,
            'name' => $r->name,
            'site' => $r->site,
            'rate' => $r->rate,
            'chronicle' => $r->chronicle,
            'opening_date' => $r->openingDate->format('Y-m-d'),
        ];

        return [
            'mode' => $this->executed ? 'execute' : 'preview',
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'source' => 'https://l2oops.com/',
            'cards_on_page' => $this->cardCount,
            'found' => $this->found,
            'added' => \count($this->added),
            'skipped' => \count($this->skipped),
            'skipped_by_reason' => $this->skippedByReason(),
            'warnings' => array_map(static fn (L2oopsGroupWarning $w): array => $w->toArray() + ['message' => $w->message()], $this->warnings),
            'added_servers' => array_map($line, $this->added),
            'skipped_servers' => array_map(
                static fn (array $item): array => $line($item['record']) + ['reason' => $item['reason']->value],
                $this->skipped,
            ),
        ];
    }
}
