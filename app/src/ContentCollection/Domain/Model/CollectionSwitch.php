<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * On/off switch of the whole collection (code "all") or of one section (the section code).
 * A switch without a record is off.
 *
 * A section switches itself off ("paused") when its limit per run was reached in 3 executed runs in a row:
 * that looks like a flood of the source (T-166, Р2). Only switching the section on again lifts the pause.
 */
class CollectionSwitch
{
    public const string COLLECTION = 'all';

    /** Executed runs in a row with the limit reached that pause the section. */
    public const int RUNS_TO_PAUSE = 3;

    private \DateTimeImmutable $updatedAt;

    private ?\DateTimeImmutable $pausedSince = null;

    private ?int $pausedRunId = null;

    /** Executed runs in a row, the latest included, where the limit of the section was reached. */
    private int $limitStreak = 0;

    public function __construct(
        private string $code,
        private bool $enabled,
        \DateTimeImmutable $now,
    ) {
        $this->updatedAt = $now;
    }

    /**
     * Switching on lifts the pause and starts counting runs with the limit reached anew; switching off keeps the pause.
     */
    public function change(bool $enabled, \DateTimeImmutable $now): void
    {
        if ($enabled) {
            $this->pausedSince = null;
            $this->pausedRunId = null;
            $this->limitStreak = 0;
        }

        if ($enabled === $this->enabled) {
            return;
        }

        $this->enabled = $enabled;
        $this->updatedAt = $now;
    }

    /**
     * Counts an executed (not dry) run of the section.
     *
     * @return bool whether the section has just been paused by this run
     */
    public function countRun(bool $limitReached, int $runId, \DateTimeImmutable $now): bool
    {
        if (!$limitReached) {
            $this->limitStreak = 0;

            return false;
        }

        ++$this->limitStreak;

        if ($this->limitStreak < self::RUNS_TO_PAUSE || !$this->enabled) {
            return false;
        }

        $this->enabled = false;
        $this->pausedSince = $now;
        $this->pausedRunId = $runId;
        $this->updatedAt = $now;

        return true;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function isPaused(): bool
    {
        return null !== $this->pausedSince;
    }

    public function pausedSince(): ?\DateTimeImmutable
    {
        return $this->pausedSince;
    }

    public function pausedRunId(): ?int
    {
        return $this->pausedRunId;
    }

    public function limitStreak(): int
    {
        return $this->limitStreak;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
