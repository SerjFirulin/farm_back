<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

final readonly class CleanupResult
{
    public function __construct(
        public CleanupReport $report,
        public string $backupPath,
    ) {
    }
}
