<?php

declare(strict_types=1);

namespace App\Admin\Application\Dashboard;

interface DashboardQueries
{
    /**
     * @param bool $withUsers false leaves DashboardCounts::$users null without counting users
     */
    public function counts(\DateTimeImmutable $now, bool $withUsers): DashboardCounts;
}
