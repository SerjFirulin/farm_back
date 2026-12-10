<?php

declare(strict_types=1);

namespace App\Admin\Application\Dashboard;

final readonly class DashboardCounts
{
    public function __construct(
        public int $games,
        public int $servers,
        /** Placements shown on the site right now. */
        public int $activePlacements,
        /** Disabled placements: ended or switched off by an administrator. */
        public int $disabledPlacements,
        public int $news,
        public int $users,
        public int $newFeedback,
    ) {
    }
}
