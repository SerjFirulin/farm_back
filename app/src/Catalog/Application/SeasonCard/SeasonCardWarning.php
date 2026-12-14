<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

/**
 * Why the card is not shown on the game page. The card is still changed: the warning only tells the content duty.
 */
enum SeasonCardWarning: string
{
    /** No active placement of the card in the group covers the current moment: it has expired, is disabled or has not started. */
    case PlacementNotCurrent = 'placement_not_current';

    case GroupInactive = 'group_inactive';

    case CardInactive = 'card_inactive';

    case GameInactive = 'game_inactive';
}
