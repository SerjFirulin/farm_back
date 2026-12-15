<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Application\Feed\FeedRecord;

/**
 * Signs of a league or season in the title of a source record (T-166, document analyst, 3.1): such records go first in
 * the section "news" and are the only ones the section "leagues" considers (4.2).
 */
final class LeagueSigns
{
    private const string PATTERN = '/Season|League|Now Live|is Live|What You Need to Know|Full Release|(?<![\d.])\d+\.\d+\.0(?![\d.])/iu';

    public static function inTitle(FeedRecord $record): bool
    {
        return 1 === preg_match(self::PATTERN, $record->title ?? '');
    }
}
