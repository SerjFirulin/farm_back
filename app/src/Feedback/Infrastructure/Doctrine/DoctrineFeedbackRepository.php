<?php

declare(strict_types=1);

namespace App\Feedback\Infrastructure\Doctrine;

use App\Feedback\Domain\FeedbackRepository;
use App\Feedback\Domain\Model\FeedbackComment;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Domain\Model\FeedbackStatus;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineFeedbackRepository implements FeedbackRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(FeedbackMessage $message): void
    {
        $this->writer->save($message);
    }

    public function addComment(FeedbackComment $comment): void
    {
        $this->writer->save($comment);
    }

    public function findById(int $id): ?FeedbackMessage
    {
        return $this->entityManager->find(FeedbackMessage::class, $id);
    }

    public function comments(FeedbackMessage $message): array
    {
        return $this->entityManager->getRepository(FeedbackComment::class)->findBy(['message' => $message], ['id' => 'ASC']);
    }

    public function paginate(PageRequest $request, ?FeedbackStatus $status): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(FeedbackMessage::class, 'm')
            ->orderBy('m.id', 'DESC');

        if (null !== $status) {
            $queryBuilder->andWhere('m.status = :status')->setParameter('status', $status->value);
        }

        return QueryPaginator::paginate($queryBuilder, FeedbackMessage::class, $request);
    }

    public function countByStatus(FeedbackStatus $status): int
    {
        return $this->entityManager->getRepository(FeedbackMessage::class)->count(['status' => $status]);
    }
}
