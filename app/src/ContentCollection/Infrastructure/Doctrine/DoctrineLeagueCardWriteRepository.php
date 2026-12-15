<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Doctrine;

use App\ContentCollection\Domain\LeagueCardWriteRepository;
use App\ContentCollection\Domain\Model\LeagueCardWrite;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineLeagueCardWriteRepository implements LeagueCardWriteRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function findByServerId(int $serverId): ?LeagueCardWrite
    {
        return $this->entityManager->getRepository(LeagueCardWrite::class)->findOneBy(['serverId' => $serverId]);
    }

    public function save(LeagueCardWrite $write): void
    {
        $this->writer->save($write);
    }
}
