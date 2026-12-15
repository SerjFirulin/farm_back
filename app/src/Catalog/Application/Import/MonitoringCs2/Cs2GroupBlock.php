<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * Why a guarded run adds nothing to the group "new". The group settings are never changed by the import.
 */
enum Cs2GroupBlock
{
    case NoGroup;

    /** Switched off by an administrator on purpose. */
    case GroupInactive;

    /**
     * An ordinary (not Premium) active placement of a VIP server (a server of the business, T-136): new servers would push
     * it down the block sorted by the date of adding. Premium placements stay above ordinary ones and do not block.
     */
    case BusinessPlacements;
}
