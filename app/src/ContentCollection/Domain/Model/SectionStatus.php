<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * State of one section within a run (contract of T-165, section 2.2).
 */
enum SectionStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Ok = 'ok';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Disabled = 'disabled';

    public function isOpen(): bool
    {
        return self::Pending === $this || self::Running === $this;
    }

    /**
     * The section was executed to an end, whatever the outcome.
     */
    public function isExecuted(): bool
    {
        return self::Ok === $this || self::Skipped === $this || self::Failed === $this;
    }
}
