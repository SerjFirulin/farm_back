<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * The server list of the monitoringcs2.com public API: one request per run.
 */
interface Cs2ServerListFetcher
{
    /**
     * Raw JSON body of the first $limit servers in the order of the source rating.
     *
     * @throws Cs2SourceException when the API does not answer with a JSON body within the limits
     */
    public function fetch(int $limit): string;
}
