<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

interface Backup
{
    /**
     * Saves the whole database and the given uploaded files.
     *
     * @param list<string> $mediaPaths storage paths of files that are about to be deleted
     *
     * @return string location of the backup
     */
    public function create(array $mediaPaths): string;
}
