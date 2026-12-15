<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

enum ItemOutcome: string
{
    /** Added to the catalog; in a dry run, would be added. */
    case Added = 'added';
    case Skipped = 'skipped';
}
