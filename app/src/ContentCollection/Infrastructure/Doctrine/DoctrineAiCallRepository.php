<?php

declare(strict_types=1);

namespace App\ContentCollection\Infrastructure\Doctrine;

use App\ContentCollection\Domain\AiCallRepository;
use App\ContentCollection\Domain\Model\AiCall;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAiCallRepository implements AiCallRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function add(AiCall $call): void
    {
        $this->writer->save($call);
    }

    public function countInRun(int $runId): int
    {
        return self::count($this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM content_collection_ai_calls WHERE run_id = ?', [$runId]));
    }

    public function countSince(\DateTimeImmutable $time): int
    {
        return self::count($this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM content_collection_ai_calls WHERE created_at >= ?',
            [$time],
            [Types::DATETIME_IMMUTABLE],
        ));
    }

    public function hasStopInRun(int $runId): bool
    {
        return false !== $this->entityManager->getConnection()->fetchOne('SELECT 1 FROM content_collection_ai_calls WHERE run_id = ? AND stops_calls LIMIT 1', [$runId]);
    }

    private static function count(mixed $value): int
    {
        if (!\is_int($value)) {
            throw new \UnexpectedValueException('COUNT(*) did not return an integer.');
        }

        return $value;
    }
}
