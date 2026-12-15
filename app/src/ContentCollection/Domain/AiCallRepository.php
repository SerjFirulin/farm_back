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
     * The first request of the run that stopped the requests; null when no request of the run stopped them.
     */
    public function findStopInRun(int $runId): ?AiCall;
}
