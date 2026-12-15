<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use OpenApi\Attributes as OA;

final readonly class SitePathsView
{
    public function __construct(
        #[OA\Property(example: '/ru/news/131')]
        public string $ru,
        #[OA\Property(example: '/en/news/131')]
        public string $en,
    ) {
    }
}
