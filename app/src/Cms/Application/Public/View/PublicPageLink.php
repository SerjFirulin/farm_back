<?php

declare(strict_types=1);

namespace App\Cms\Application\Public\View;

final readonly class PublicPageLink
{
    public function __construct(
        /** Site link: /{locale}/pages/{slug}. */
        public string $slug,
        public string $title,
    ) {
    }
}
