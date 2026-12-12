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

    /**
     * SKIP LOCKED: the second of two concurrent requests with one token does not wait for the first one
     * and does not see the token, instead of consuming it again after the first commits.
     */
    public function consume(string $tokenHash, \DateTimeImmutable $now): ?int
    {
        $userId = $this->entityManager->getConnection()->fetchOne(
            'DELETE FROM user_password_reset_tokens
                WHERE id = (
                    SELECT id FROM user_password_reset_tokens
                    WHERE token_hash = :tokenHash AND expires_at > :now
                    FOR UPDATE SKIP LOCKED
                )
                RETURNING user_id',
            ['tokenHash' => $tokenHash, 'now' => $now],
            ['now' => Types::DATETIME_IMMUTABLE],
        );

        if (false === $userId) {
            return null;
        }

        if (!\is_int($userId)) {
            throw new \UnexpectedValueException('Password reset token user id is not an integer.');
        }

        return $userId;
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
