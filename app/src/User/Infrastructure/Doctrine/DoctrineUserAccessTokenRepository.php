<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Doctrine;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserAccessToken;
use App\User\Domain\UserAccessTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserAccessTokenRepository implements UserAccessTokenRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function add(UserAccessToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function findById(int $id): ?UserAccessToken
    {
        return $this->entityManager->find(UserAccessToken::class, $id);
    }

    public function findByHash(string $tokenHash): ?UserAccessToken
    {
        return $this->entityManager->getRepository(UserAccessToken::class)
            ->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function remove(UserAccessToken $token): void
    {
        $this->entityManager->remove($token);
        $this->entityManager->flush();
    }

    public function removeAllOfUserExcept(User $user, int $keptTokenId): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(UserAccessToken::class, 't')
            ->where('t.user = :user')
            ->andWhere('t.id <> :keptTokenId')
            ->setParameter('user', $user->id())
            ->setParameter('keptTokenId', $keptTokenId)
            ->getQuery()
            ->execute();
    }

    public function removeAllOfUser(User $user): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(UserAccessToken::class, 't')
            ->where('t.user = :user')
            ->setParameter('user', $user->id())
            ->getQuery()
            ->execute();
    }

    public function removeExpired(\DateTimeImmutable $now): int
    {
        return $this->entityManager->createQueryBuilder()
            ->delete(UserAccessToken::class, 't')
            ->where('t.expiresAt <= :now')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
