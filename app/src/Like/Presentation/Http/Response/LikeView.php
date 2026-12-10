<?php

declare(strict_types=1);

namespace App\Like\Presentation\Http\Response;

final readonly class LikeView
{
    public function __construct(
        public int $likesCount,
        public bool $liked = true,
    ) {
    }
}
