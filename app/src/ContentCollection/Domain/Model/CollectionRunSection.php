<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Outcome of one section within a run, with every source record it considered.
 * Records of runs before T-166 have no label, warnings and the other fields of T-166: they are read with defaults.
 *
 * @phpstan-type StoredEntity array{type: string, id: int, admin_path: string, site_paths?: array{ru: string, en: string}|null}
 * @phpstan-type StoredWarning array{code: string, text: string, detail: ?string}
 * @phpstan-type StoredChange array{field: string, label: string, before: ?string, after: ?string}
 * @phpstan-type StoredItem array{
 *     outcome: string,
 *     outcome_text?: string,
 *     reason: ?string,
 *     reason_text: ?string,
 *     title: ?string,
 *     subtitle: ?string,
 *     source_url: ?string,
 *     source_published_at?: ?string,
 *     entity: ?StoredEntity,
 *     note?: ?string,
 *     attempts?: ?int,
 *     will_retry?: ?bool,
 *     check?: ?string,
 *     changes?: list<StoredChange>|null,
 *     warnings?: list<StoredWarning>
 * }
 */
class CollectionRunSection
{
    public const int DETAIL_MAX_LENGTH = 500;

    private ?int $id = null;

    private SectionStatus $status;

    private ?string $reasonCode = null;

    private ?string $reasonText = null;

    private ?string $detail = null;

    private ?\DateTimeImmutable $startedAt = null;

    private ?\DateTimeImmutable $finishedAt = null;

    private ?int $received = null;

    private ?int $known = null;

    private int $added = 0;

    private int $changed = 0;

    private int $skipped = 0;

    /** @var list<StoredItem> */
    private array $items = [];

    /** @var list<StoredWarning> */
    private array $warnings = [];

    /**
     * @param SectionReason|null $disabledReason why a section that does not run is off; null — its switch is off
     */
    public function __construct(
        private CollectionRun $run,
        private int $position,
        private string $code,
        private string $name,
        bool $enabled,
        ?SectionReason $disabledReason = null,
    ) {
        $this->status = $enabled ? SectionStatus::Pending : SectionStatus::Disabled;

        if (!$enabled) {
            $this->setReason($disabledReason ?? SectionReason::sectionDisabled());
        }
    }

    public function start(\DateTimeImmutable $now): void
    {
        $this->assertStatus(SectionStatus::Pending);
        $this->status = SectionStatus::Running;
        $this->startedAt = $now;
    }

    public function finish(SectionResult $result, \DateTimeImmutable $now): void
    {
        $this->assertStatus(SectionStatus::Running);
        $this->status = $result->status;
        $this->setReason($result->reason);
        $this->detail = self::detailText($result->detail);
        $this->received = $result->received;
        $this->known = $result->known;
        $this->finishedAt = $now;
        $this->items = [];
        $this->warnings = array_map(static fn (CollectionWarning $warning): array => $warning->toArray(), $result->warnings);
        $this->added = 0;
        $this->changed = 0;
        $this->skipped = 0;

        foreach ($result->items as $item) {
            $this->items[] = self::storedItem($item);

            match ($item->outcome) {
                ItemOutcome::Added => ++$this->added,
                ItemOutcome::Changed => ++$this->changed,
                ItemOutcome::Skipped => ++$this->skipped,
            };
        }
    }

    /**
     * A warning found by the framework after the section finished (the section switched itself off).
     */
    public function addWarning(CollectionWarning $warning): void
    {
        if ($this->status->isOpen()) {
            throw new \LogicException(\sprintf('Section "%s" is not finished.', $this->code));
        }

        $this->warnings[] = $warning->toArray();
    }

    /**
     * Ends a pending or running section with a failure of the framework: time budget, abandoned run, crash.
     *
     * @param \DateTimeImmutable|null $now null when the end is unknown (the run was abandoned)
     */
    public function fail(SectionReason $reason, ?string $detail, ?\DateTimeImmutable $now): void
    {
        if (!$this->status->isOpen()) {
            throw new \LogicException(\sprintf('Section "%s" is already %s.', $this->code, $this->status->value));
        }

        $this->status = SectionStatus::Failed;
        $this->setReason($reason);
        $this->detail = self::detailText($detail);

        if (null !== $this->startedAt) {
            $this->finishedAt = $now;
        }
    }

    public function run(): CollectionRun
    {
        return $this->run;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function status(): SectionStatus
    {
        return $this->status;
    }

    public function reason(): ?SectionReason
    {
        if (null === $this->reasonCode || null === $this->reasonText) {
            return null;
        }

        return new SectionReason($this->reasonCode, $this->reasonText);
    }

    public function detail(): ?string
    {
        return $this->detail;
    }

    public function startedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function finishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function received(): ?int
    {
        return $this->received;
    }

    public function known(): ?int
    {
        return $this->known;
    }

    public function added(): int
    {
        return $this->added;
    }

    public function changed(): int
    {
        return $this->changed;
    }

    public function skipped(): int
    {
        return $this->skipped;
    }

    /**
     * @return array<string, int> item reason code => number of skipped items
     */
    public function skippedByReason(): array
    {
        $counts = [];

        foreach ($this->items as $item) {
            if (null !== $item['reason']) {
                $counts[$item['reason']] = ($counts[$item['reason']] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @return list<CollectedItem>
     */
    public function items(): array
    {
        return array_map(self::restoredItem(...), $this->items);
    }

    /**
     * @return list<CollectionWarning>
     */
    public function warnings(): array
    {
        return array_map(CollectionWarning::fromArray(...), $this->warnings);
    }

    private function assertStatus(SectionStatus $expected): void
    {
        if ($expected !== $this->status) {
            throw new \LogicException(\sprintf('Section "%s" is %s, expected %s.', $this->code, $this->status->value, $expected->value));
        }
    }

    private function setReason(?SectionReason $reason): void
    {
        $this->reasonCode = $reason?->code;
        $this->reasonText = $reason?->text;
    }

    private static function detailText(?string $detail): ?string
    {
        return PlainText::cut($detail, self::DETAIL_MAX_LENGTH);
    }

    /**
     * @return StoredItem
     */
    private static function storedItem(CollectedItem $item): array
    {
        return [
            'outcome' => $item->outcome->value,
            'outcome_text' => $item->outcomeText,
            'reason' => $item->reason?->code,
            'reason_text' => $item->reason?->text,
            'title' => $item->title,
            'subtitle' => $item->subtitle,
            'source_url' => $item->sourceUrl,
            'source_published_at' => $item->sourcePublishedAt?->format(\DateTimeInterface::ATOM),
            'entity' => null === $item->entity ? null : [
                'type' => $item->entity->type,
                'id' => $item->entity->id,
                'admin_path' => $item->entity->adminPath,
                'site_paths' => $item->entity->sitePaths,
            ],
            'note' => $item->note,
            'attempts' => $item->attempts,
            'will_retry' => $item->willRetry,
            'check' => $item->check,
            'changes' => null === $item->changes ? null : array_map(static fn (ItemChange $change): array => $change->toArray(), $item->changes),
            'warnings' => array_map(static fn (CollectionWarning $warning): array => $warning->toArray(), $item->warnings),
        ];
    }

    /**
     * @param StoredItem $item
     */
    private static function restoredItem(array $item): CollectedItem
    {
        $entity = $item['entity'];
        $reason = null === $item['reason'] || null === $item['reason_text'] ? null : new ItemReason($item['reason'], $item['reason_text']);
        $publishedAt = $item['source_published_at'] ?? null;
        $changes = $item['changes'] ?? null;

        return new CollectedItem(
            ItemOutcome::from($item['outcome']),
            $reason,
            $item['title'],
            $item['subtitle'],
            $item['source_url'],
            null === $entity ? null : new EntityRef($entity['type'], $entity['id'], $entity['admin_path'], $entity['site_paths'] ?? null),
            $item['outcome_text'] ?? null,
            null === $publishedAt ? null : new \DateTimeImmutable($publishedAt),
            $item['note'] ?? null,
            $item['attempts'] ?? null,
            $item['will_retry'] ?? null,
            $item['check'] ?? null,
            null === $changes ? null : array_map(ItemChange::fromArray(...), $changes),
            array_map(CollectionWarning::fromArray(...), $item['warnings'] ?? []),
        );
    }
}
