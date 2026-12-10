<?php

declare(strict_types=1);

namespace App\User\Domain;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\User\Domain\Exception\EmailAlreadyRegistered;
use App\User\Domain\Model\User;

interface UserRepository
{
    /**
     * @throws EmailAlreadyRegistered
     */
    public function add(User $user): void;

    public function save(User $user): void;

    public function findById(int $id): ?User;

    public function findByEmail(string $email): ?User;

    /**
     * @return Page<User> newest first
     */
    public function paginate(PageRequest $request, ?string $emailSearch): Page;
}
