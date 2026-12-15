<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

/**
 * One GET request for a feed: no redirects, at most 2 MB.
 */
interface FeedFetcher
{
    /**
     * @param string $url            the address of the feed or of its stub on the stand
     * @param float  $timeoutSeconds the whole request, the answer included
     *
     * @return string the body
     *
     * @throws FeedSourceException
     */
    public function fetch(string $url, float $timeoutSeconds): string;
}
