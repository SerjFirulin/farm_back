<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Response;

use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;

final readonly class ServerGroupView
{
    /**
     * @param array<string, string> $title
     */
    public function __construct(
        public int $id,
        public int $gameId,
        public string $code,
        public array $title,
        public int $position,
        public bool $isActive,
        public ?int $serversLimit,
        public ServerGroupSortMode $sortMode,
        public ServerGroupDisplayMode $displayMode,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromGroup(ServerGroup $group): self
    {
        return new self(
            $group->id(),
            $group->game()->id(),
            $group->code(),
            $group->title()->toArray(),
            $group->position(),
            $group->isActive(),
            $group->serversLimit(),
            $group->sortMode(),
            $group->displayMode(),
            $group->createdAt(),
            $group->updatedAt(),
        );
    }
}
