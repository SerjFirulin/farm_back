<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Domain\LocalizedText;

final readonly class GroupSpec
{
    public function __construct(
        public string $code,
        public LocalizedText $title,
        public int $position,
        public ServerGroupSortMode $sortMode,
        public ?int $serversLimit,
    ) {
    }
}
