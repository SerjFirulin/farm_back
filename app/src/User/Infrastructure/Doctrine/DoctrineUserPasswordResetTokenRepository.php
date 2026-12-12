<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Doctrine;

use App\User\Domain\Model\User;
use App\User\Domain\Model\UserPasswordResetToken;
use App\User\Domain\UserPasswordResetTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserPasswordResetTokenRepository implements UserPasswordResetTokenRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function add(UserPasswordResetToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function findByHash(string $tokenHash): ?UserPasswordResetToken
    {
        return $this->entityManager->getRepository(UserPasswordResetToken::class)
            ->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function removeAllOfUser(User $user): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(UserPasswordResetToken::class, 't')
            ->where('t.user = :user')
            ->setParameter('user', $user->id())
            ->getQuery()
            ->execute();
    }

    public function removeExpired(\DateTimeImmutable $now): int
    {
        return $this->entityManager->createQueryBuilder()
            ->delete(UserPasswordResetToken::class, 't')
            ->where('t.expiresAt <= :now')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
