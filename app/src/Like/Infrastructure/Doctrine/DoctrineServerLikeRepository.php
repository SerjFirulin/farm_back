<?php

declare(strict_types=1);

namespace App\Like\Infrastructure\Doctrine;

use App\Like\Domain\Model\ServerLike;
use App\Like\Domain\ServerLikeRepository;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Infrastructure\Doctrine\EntityWriter;

final readonly class DoctrineServerLikeRepository implements ServerLikeRepository
{
    public function __construct(
        private EntityWriter $writer,
    ) {
    }

    public function add(ServerLike $like): void
    {
        $this->writer->save(
            $like,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('already_liked', 'You have already liked this server.', $exception),
        );
    }
}
