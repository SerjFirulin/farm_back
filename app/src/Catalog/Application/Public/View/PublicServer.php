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
        /** Show the VIP mark: the server is placed by the administration; false for servers of the automatic CS2 import (T-136). */
        public bool $isVip,
        public ?string $description,
        public int $likesCount,
        public int $online,
        public ?int $maxOnline,
        public ?string $openingDate,
        public ?string $openingTime,
        public array $attributes,
        /** Whether the current user has liked the server; false for guests. Not cached: set after reading the shared cache. */
        public bool $liked,
    ) {
    }

    public function withLiked(bool $liked): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->url,
            $this->logoUrl,
            $this->isVip,
            $this->description,
            $this->likesCount,
            $this->online,
            $this->maxOnline,
            $this->openingDate,
            $this->openingTime,
            $this->attributes,
            $liked,
        );
    }
}
