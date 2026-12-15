<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Result of a content collection run (contract of T-165, section 2.1).
 */
enum RunStatus: string
{
    case Running = 'running';
    case Ok = 'ok';
    case Partial = 'partial';
    case Failed = 'failed';
    case Skipped = 'skipped';
    case Abandoned = 'abandoned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
