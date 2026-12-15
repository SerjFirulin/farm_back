<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\ContentCollection\Domain\Model\SectionReason;

/**
 * The section switched itself off (T-166, contract, 3.1); switching it on lifts the pause.
 */
final readonly class SectionPauseView
{
    public function __construct(
        public string $reason,
        public string $reasonText,
        public \DateTimeImmutable $since,
        public ?int $runId,
    ) {
    }

    public static function fromSwitch(CollectionSwitch $switch): ?self
    {
        $since = $switch->pausedSince();

        if (null === $since) {
            return null;
        }

        $reason = SectionReason::floodSuspected();

        return new self($reason->code, $reason->text, $since, $switch->pausedRunId());
    }
}
