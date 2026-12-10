<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Server and group of a new placement; both are fixed for the placement's lifetime.
 */
final readonly class PlacementTargetRequest
{
    public function __construct(
        #[Assert\Positive]
        public int $serverId,

        #[Assert\Positive]
        public int $groupId,
    ) {
    }
}
