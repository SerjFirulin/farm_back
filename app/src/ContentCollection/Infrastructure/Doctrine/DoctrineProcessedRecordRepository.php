<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Doctrine;

use App\ContentCollection\Domain\Model\ProcessedRecord;
use App\ContentCollection\Domain\ProcessedRecordRepository;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineProcessedRecordRepository implements ProcessedRecordRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function findBySection(string $section, array $sourceUrls): array
    {
        if ([] === $sourceUrls) {
            return [];
        }

        /** @var list<ProcessedRecord> $records */
        $records = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(ProcessedRecord::class, 'p')
            ->where('p.section = :section')
            ->andWhere('p.sourceUrl IN (:urls)')
            ->setParameter('section', $section)
            ->setParameter('urls', array_values(array_unique($sourceUrls)))
            ->getQuery()
            ->getResult();

        $bySourceUrl = [];

        foreach ($records as $record) {
            $bySourceUrl[$record->sourceUrl()] = $record;
        }

        return $bySourceUrl;
    }

    public function save(ProcessedRecord $record): void
    {
        $this->writer->save($record);
    }
}
