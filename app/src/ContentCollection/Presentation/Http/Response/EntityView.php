<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

final readonly class EntityView
{
    public function __construct(
        public string $type,
        public int $id,
        public string $adminPath,
    ) {
    }
}
