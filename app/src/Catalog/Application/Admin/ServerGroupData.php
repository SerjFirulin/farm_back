<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Domain\LocalizedText;

final readonly class ServerGroupData
{
    public function __construct(
        public string $code,
        public LocalizedText $title,
        public int $position,
        public bool $active,
        public ?int $serversLimit,
        public ServerGroupSortMode $sortMode,
        public ServerGroupDisplayMode $displayMode,
    ) {
    }
}
