<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Outcome of one section within a run, with every source record it considered.
 *
 * @phpstan-type StoredEntity array{type: string, id: int, admin_path: string}
 * @phpstan-type StoredItem array{outcome: string, reason: ?string, reason_text: ?string, title: ?string, subtitle: ?string, source_url: ?string, entity: ?StoredEntity}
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

    private int $added = 0;

    private int $skipped = 0;

    /** @var list<StoredItem> */
    private array $items = [];

    public function __construct(
        private CollectionRun $run,
        private int $position,
        private string $code,
        private string $name,
        bool $enabled,
    ) {
        $this->status = $enabled ? SectionStatus::Pending : SectionStatus::Disabled;

        if (!$enabled) {
            $this->setReason(SectionReason::sectionDisabled());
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
        $this->finishedAt = $now;
        $this->items = [];
        $this->added = 0;
        $this->skipped = 0;

        foreach ($result->items as $item) {
            $this->items[] = self::storedItem($item);

            if (ItemOutcome::Added === $item->outcome) {
                ++$this->added;
            } else {
                ++$this->skipped;
            }
        }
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

    public function added(): int
    {
        return $this->added;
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
        if (null === $detail) {
            return null;
        }

        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($detail)));

        return '' === $clean ? null : mb_substr($clean, 0, self::DETAIL_MAX_LENGTH);
    }

    /**
     * @return StoredItem
     */
    private static function storedItem(CollectedItem $item): array
    {
        return [
            'outcome' => $item->outcome->value,
            'reason' => $item->reason?->code,
            'reason_text' => $item->reason?->text,
            'title' => $item->title,
            'subtitle' => $item->subtitle,
            'source_url' => $item->sourceUrl,
            'entity' => null === $item->entity ? null : [
                'type' => $item->entity->type,
                'id' => $item->entity->id,
                'admin_path' => $item->entity->adminPath,
            ],
        ];
    }

    /**
     * @param StoredItem $item
     */
    private static function restoredItem(array $item): CollectedItem
    {
        $entity = $item['entity'];
        $reason = null === $item['reason'] || null === $item['reason_text'] ? null : new ItemReason($item['reason'], $item['reason_text']);

        return new CollectedItem(
            ItemOutcome::from($item['outcome']),
            $reason,
            $item['title'],
            $item['subtitle'],
            $item['source_url'],
            null === $entity ? null : new EntityRef($entity['type'], $entity['id'], $entity['admin_path']),
        );
    }
}
