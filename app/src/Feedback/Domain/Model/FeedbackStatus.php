<?php

declare(strict_types=1);

namespace App\Feedback\Domain\Model;

enum FeedbackStatus: string
{
    case New = 'new';
    case Processed = 'processed';
    case Closed = 'closed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
