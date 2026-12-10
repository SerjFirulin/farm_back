<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Doctrine;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use App\User\Domain\Exception\EmailAlreadyRegistered;
use App\User\Domain\Model\User;
use App\User\Domain\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserRepository implements UserRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function add(User $user): void
    {
        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new EmailAlreadyRegistered($exception);
        }
    }

    public function save(User $user): void
    {
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function paginate(PageRequest $request, ?string $emailSearch): Page
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->orderBy('u.id', 'DESC');

        if (null !== $emailSearch) {
            $queryBuilder->andWhere('u.email LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($emailSearch), '%_\\').'%');
        }

        return QueryPaginator::paginate($queryBuilder, User::class, $request);
    }

    public function findById(int $id): ?User
    {
        return $this->entityManager->find(User::class, $id);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => User::normalizeEmail($email)]);
    }
}
