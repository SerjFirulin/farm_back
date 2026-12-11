<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

interface L2oopsPageFetcher
{
    /**
     * Returns the HTML of the l2oops.com main page, the only page the import reads.
     *
     * @throws L2oopsSourceException
     */
    public function fetchMainPage(): string;
}
