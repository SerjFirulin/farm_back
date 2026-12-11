<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

use App\Media\Application\FileStorage;
use App\Shared\Application\Cache\Cache;

/**
 * Removes records created for tests and checks. Nothing is deleted unless the backup has been written.
 */
final readonly class TestDataCleanup
{
    public function __construct(
        private TestDataStore $store,
        private Backup $backup,
        private FileStorage $storage,
        private Cache $cache,
    ) {
    }

    public function preview(CleanupCriteria $criteria): CleanupReport
    {
        return $this->store->clean($criteria, false);
    }

    public function run(CleanupCriteria $criteria): CleanupResult
    {
        $backupPath = $this->backup->create($this->preview($criteria)->mediaPaths);

        $report = $this->store->clean($criteria, true);

        foreach ($report->mediaPaths as $path) {
            $this->storage->delete($path);
        }

        $this->cache->clear();

        return new CleanupResult($report, $backupPath);
    }
}
