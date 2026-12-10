<?php

declare(strict_types=1);

namespace App\Settings\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CacheClearRequest
{
    public function __construct(
        /** Omit to clear the cache of the whole site. */
        #[Assert\Positive]
        public ?int $gameId = null,
    ) {
    }
}
