<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Response;

use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementType;

final readonly class PlacementView
{
    /**
     * @param array{id: int, name: string}                               $server
     * @param array{id: int, code: string, title: array<string, string>} $group
     */
    public function __construct(
        public int $id,
        public array $server,
        public array $group,
        public PlacementType $type,
        public ?int $position,
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $expiresAt,
        public PlacementStatus $status,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromPlacement(Placement $placement): self
    {
        $terms = $placement->terms();

        return new self(
            $placement->id(),
            ['id' => $placement->server()->id(), 'name' => $placement->server()->name()],
            ['id' => $placement->group()->id(), 'code' => $placement->group()->code(), 'title' => $placement->group()->title()->toArray()],
            $terms->type,
            $terms->position,
            $terms->startsAt,
            $terms->expiresAt,
            $placement->status(),
            $placement->createdAt(),
            $placement->updatedAt(),
        );
    }
}
