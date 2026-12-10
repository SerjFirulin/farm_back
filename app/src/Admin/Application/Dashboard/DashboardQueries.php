<?php

declare(strict_types=1);

namespace App\Admin\Application\Dashboard;

interface DashboardQueries
{
    public function counts(\DateTimeImmutable $now): DashboardCounts;
}
