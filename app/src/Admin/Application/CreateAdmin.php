<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\Exception\AdminEmailAlreadyTaken;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Application\Security\PasswordHasher;
use Psr\Clock\ClockInterface;

final readonly class CreateAdmin
{
    public function __construct(
        private AdminRepository $admins,
        private PasswordHasher $passwordHasher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AdminEmailAlreadyTaken
     */
    public function create(string $email, #[\SensitiveParameter] string $plainPassword, AdminRole $role): Admin
    {
        $admin = new Admin($email, $this->passwordHasher->hash($plainPassword), $role, $this->clock->now());
        $this->admins->add($admin);

        return $admin;
    }
}
