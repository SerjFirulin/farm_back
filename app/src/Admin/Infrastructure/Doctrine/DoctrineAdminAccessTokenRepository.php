<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Doctrine;

use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminAccessToken;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAdminAccessTokenRepository implements AdminAccessTokenRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function add(AdminAccessToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function findById(int $id): ?AdminAccessToken
    {
        return $this->entityManager->find(AdminAccessToken::class, $id);
    }

    public function findByHash(string $tokenHash): ?AdminAccessToken
    {
        return $this->entityManager->getRepository(AdminAccessToken::class)
            ->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function remove(AdminAccessToken $token): void
    {
        $this->entityManager->remove($token);
        $this->entityManager->flush();
    }

    public function removeAllOfAdmin(Admin $admin): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(AdminAccessToken::class, 't')
            ->where('t.admin = :admin')
            ->setParameter('admin', $admin->id())
            ->getQuery()
            ->execute();
    }

    public function removeExpired(\DateTimeImmutable $now): int
    {
        return $this->entityManager->createQueryBuilder()
            ->delete(AdminAccessToken::class, 't')
            ->where('t.expiresAt <= :now')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
