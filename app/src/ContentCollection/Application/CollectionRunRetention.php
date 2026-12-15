<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Domain\CollectionRunRepository;
use Psr\Clock\ClockInterface;

/**
 * Run results are kept for 90 days (document analyst of T-165, 5.1).
 */
final readonly class CollectionRunRetention
{
    public const string KEEP = 'P90D';

    public function __construct(
        private CollectionRunRepository $runs,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int number of removed runs
     */
    public function removeExpired(): int
    {
        return $this->runs->removeFinishedStartedBefore($this->clock->now()->sub(new \DateInterval(self::KEEP)));
    }
}
