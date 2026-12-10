<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Flushes single-entity changes and turns database constraint violations into domain errors.
 * Constraints are the source of truth for uniqueness and references, so concurrent requests cannot bypass them.
 */
final readonly class EntityWriter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param (\Closure(UniqueConstraintViolationException): \Throwable)|null $onUniqueViolation
     */
    public function save(object $entity, ?\Closure $onUniqueViolation = null): void
    {
        $this->entityManager->persist($entity);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw null === $onUniqueViolation ? $exception : $onUniqueViolation($exception);
        }
    }

    /**
     * @param (\Closure(ForeignKeyConstraintViolationException): \Throwable)|null $onReferenced
     */
    public function remove(object $entity, ?\Closure $onReferenced = null): void
    {
        $this->entityManager->remove($entity);

        try {
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $exception) {
            throw null === $onReferenced ? $exception : $onReferenced($exception);
        }
    }
}
