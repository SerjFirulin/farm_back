<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Response;

use App\Catalog\Domain\Model\Game;
use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;

final readonly class GameView
{
    /**
     * @param array<string, string> $name
     */
    public function __construct(
        public int $id,
        public string $slug,
        public array $name,
        public int $position,
        public bool $isActive,
        public ?MediaReference $logo,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromGame(Game $game, MediaUrls $media): self
    {
        return new self(
            $game->id(),
            $game->slug(),
            $game->name()->toArray(),
            $game->position(),
            $game->isActive(),
            MediaReference::of($game->logo(), $media),
            $game->createdAt(),
            $game->updatedAt(),
        );
    }
}
