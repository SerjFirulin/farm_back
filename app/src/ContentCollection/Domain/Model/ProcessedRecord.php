<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * What a section did with a source record, by the address of the record (T-166, document analyst, 2.2).
 * A record handled for good (published, changed, unchanged, skipped for good) is not considered again, even when the
 * administrator deleted the news; a put off one is considered in the next runs while it is within the window.
 * Dry runs never write here.
 */
class ProcessedRecord
{
    public const int URL_MAX_LENGTH = 2048;

    private ?int $id = null;

    private string $outcome;

    private ?string $reasonCode = null;

    private bool $final = false;

    private int $attempts = 0;

    private ?int $entityId = null;

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    private \DateTimeImmutable $firstSeenAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private string $section,
        private string $sourceUrl,
        private string $game,
        \DateTimeImmutable $now,
    ) {
        if ('' === $sourceUrl || \strlen($sourceUrl) > self::URL_MAX_LENGTH) {
            throw new \InvalidArgumentException('Invalid address of a source record.');
        }

        $this->outcome = ItemOutcome::Skipped->value;
        $this->firstSeenAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @param string|null $reasonCode item reason of a skipped record
     * @param bool        $final      handled for good: never considered again
     * @param int|null    $entityId   the news or card created, changed or found
     */
    public function settle(ItemOutcome $outcome, ?string $reasonCode, bool $final, ?int $entityId, \DateTimeImmutable $now): void
    {
        $this->outcome = $outcome->value;
        $this->reasonCode = $reasonCode;
        $this->final = $final;
        $this->entityId = $entityId;
        $this->updatedAt = $now;
    }

    /**
     * An answer of the AI service about the record was received (one of at most two attempts).
     */
    public function countAttempt(\DateTimeImmutable $now): void
    {
        ++$this->attempts;
        $this->updatedAt = $now;
    }

    /**
     * Data of the section kept with the record, for example the league block of the AI answer for the section "leagues".
     *
     * @param array<string, mixed>|null $data
     */
    public function keep(?array $data, \DateTimeImmutable $now): void
    {
        $this->data = $data;
        $this->updatedAt = $now;
    }

    public function section(): string
    {
        return $this->section;
    }

    public function sourceUrl(): string
    {
        return $this->sourceUrl;
    }

    public function game(): string
    {
        return $this->game;
    }

    public function outcome(): ItemOutcome
    {
        return ItemOutcome::from($this->outcome);
    }

    public function reasonCode(): ?string
    {
        return $this->reasonCode;
    }

    public function isFinal(): bool
    {
        return $this->final;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function entityId(): ?int
    {
        return $this->entityId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        return $this->data;
    }

    public function firstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
