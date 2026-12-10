<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Doctrine;

use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\Exception\AdminEmailAlreadyTaken;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAdminRepository implements AdminRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function add(Admin $admin): void
    {
        $this->entityManager->persist($admin);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new AdminEmailAlreadyTaken($exception);
        }
    }

    public function save(Admin $admin): void
    {
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
    }

    public function remove(Admin $admin): void
    {
        $this->entityManager->remove($admin);
        $this->entityManager->flush();
    }

    public function paginate(PageRequest $request): Page
    {
        return QueryPaginator::paginate(
            $this->entityManager->createQueryBuilder()->select('a')->from(Admin::class, 'a')->orderBy('a.id', 'ASC'),
            Admin::class,
            $request,
        );
    }

    public function countByRole(AdminRole $role): int
    {
        return $this->entityManager->getRepository(Admin::class)->count(['role' => $role]);
    }

    public function findById(int $id): ?Admin
    {
        return $this->entityManager->find(Admin::class, $id);
    }

    public function findByEmail(string $email): ?Admin
    {
        return $this->entityManager->getRepository(Admin::class)
            ->findOneBy(['email' => Admin::normalizeEmail($email)]);
    }
}
