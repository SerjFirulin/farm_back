<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\AiCall;
use App\ContentCollection\Domain\Model\AiCallResult;

interface AiCallRepository
{
    public function add(AiCall $call): void;

    public function countInRun(int $runId): int;

    public function countSince(\DateTimeImmutable $time): int;

    /**
     * How the first request of the run that stopped the requests ended; null when no request of the run stopped them.
     */
    public function findStopInRun(int $runId): ?AiCallResult;
}
