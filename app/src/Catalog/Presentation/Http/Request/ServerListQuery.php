<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ServerListQuery
{
    public function __construct(
        #[Assert\Positive]
        public ?int $gameId = null,

        /** Case-insensitive substring of the server name. */
        #[Assert\Length(min: 1, max: 255)]
        public ?string $search = null,
    ) {
    }
}
