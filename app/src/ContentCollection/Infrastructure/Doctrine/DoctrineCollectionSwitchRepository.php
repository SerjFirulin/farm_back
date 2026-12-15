<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Doctrine;

use App\ContentCollection\Domain\CollectionSwitchRepository;
use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCollectionSwitchRepository implements CollectionSwitchRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    /**
     * Always the stored state: a long-running worker must see a switch changed by another process.
     */
    public function findByCode(string $code): ?CollectionSwitch
    {
        $switch = $this->entityManager->find(CollectionSwitch::class, $code);

        if (null !== $switch) {
            $this->entityManager->refresh($switch);
        }

        return $switch;
    }

    public function save(CollectionSwitch $switch): void
    {
        $this->writer->save($switch);
    }
}
