<?php

declare(strict_types=1);

namespace App\Catalog\Application\Admin;

use App\Shared\Domain\LocalizedText;

final readonly class GameData
{
    public function __construct(
        public string $slug,
        public LocalizedText $name,
        public int $position,
        public bool $active,
        public ?int $logoId,
    ) {
    }
}
