<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

final readonly class PublicServer
{
    /**
     * @param list<PublicAttribute> $attributes in display order
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public ?string $logoUrl,
        public ?string $description,
        public int $likesCount,
        public int $online,
        public ?int $maxOnline,
        public ?string $openingDate,
        public ?string $openingTime,
        public array $attributes,
    ) {
    }
}
