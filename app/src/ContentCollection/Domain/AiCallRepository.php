<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\AiCall;

interface AiCallRepository
{
    public function add(AiCall $call): void;

    public function countInRun(int $runId): int;

    public function countSince(\DateTimeImmutable $time): int;

    /**
     * Whether a request of the run ended in an error after which no more requests are sent.
     */
    public function hasStopInRun(int $runId): bool;
}
