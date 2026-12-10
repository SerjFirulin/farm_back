<?php

declare(strict_types=1);

namespace App\Admin\Domain;

use App\Admin\Domain\Exception\AdminEmailAlreadyTaken;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface AdminRepository
{
    /**
     * @throws AdminEmailAlreadyTaken
     */
    public function add(Admin $admin): void;

    public function save(Admin $admin): void;

    public function remove(Admin $admin): void;

    public function findById(int $id): ?Admin;

    public function findByEmail(string $email): ?Admin;

    /**
     * @return Page<Admin> ordered by id
     */
    public function paginate(PageRequest $request): Page;

    public function countByRole(AdminRole $role): int;
}
