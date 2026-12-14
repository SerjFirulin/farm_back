<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

/**
 * What "app:season-card:update" did with one card. In a dry run it is what would be done.
 */
enum SeasonCardOutcome: string
{
    case Updated = 'updated';

    /** The card already has the data: nothing is written, updated_at stays as it is. */
    case Unchanged = 'unchanged';
}
