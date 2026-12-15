<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

enum ItemOutcome: string
{
    /** Added to the catalog; in a dry run, would be added. */
    case Added = 'added';
    /** An existing record (a league card) was changed; in a dry run, would be changed (T-166). */
    case Changed = 'changed';
    case Skipped = 'skipped';

    /**
     * Label of results recorded before T-166, which kept no label of their own.
     */
    public function defaultText(): string
    {
        return match ($this) {
            self::Added => 'Добавлен',
            self::Changed => 'Изменена',
            self::Skipped => 'Пропущен',
        };
    }
}
