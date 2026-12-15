<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Domain\Model\SectionReason;

/**
 * A feed was not read: no answer, an HTTP error, a body too large or not in the format of the feed.
 * The message is the technical detail for the admin screen and the log.
 */
final class FeedSourceException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly SectionReason $failure,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
