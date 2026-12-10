<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\AdminAccessTokenRepository;
use App\Admin\Domain\AdminRepository;
use App\Admin\Domain\Model\Admin;
use App\Admin\Domain\Model\AdminRole;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Administration panel accounts. The site always keeps at least one administrator.
 */
final readonly class AdminManagement
{
    public function __construct(
        private AdminRepository $admins,
        private AdminAccessTokenRepository $tokens,
        private CreateAdmin $createAdmin,
        private PasswordHasher $passwordHasher,
        private TransactionManager $transactions,
        private ClockInterface $clock,
    ) {
    }

    public function create(string $email, #[\SensitiveParameter] string $password, AdminRole $role): Admin
    {
        return $this->createAdmin->create($email, $password, $role);
    }

    /**
     * A new password signs the admin out everywhere.
     *
     * @throws DomainConflict when the last administrator would lose the role
     */
    public function update(int $id, AdminRole $role, #[\SensitiveParameter] ?string $password): Admin
    {
        $admin = $this->get($id);
        $this->assertKeepsAdministrator($admin, $role);
        $passwordHash = null === $password ? null : $this->passwordHasher->hash($password);

        $this->transactions->transactional(function () use ($admin, $role, $passwordHash): void {
            $now = $this->clock->now();
            $admin->changeRole($role, $now);

            if (null !== $passwordHash) {
                $admin->changePasswordHash($passwordHash, $now);
                $this->tokens->removeAllOfAdmin($admin);
            }
        });

        return $admin;
    }

    /**
     * @throws DomainConflict when deleting oneself or the last administrator
     */
    public function delete(int $id, int $currentAdminId): void
    {
        if ($id === $currentAdminId) {
            throw new DomainConflict('cannot_delete_self', 'You cannot delete your own account.');
        }

        $admin = $this->get($id);
        $this->assertKeepsAdministrator($admin, null);
        $this->admins->remove($admin);
    }

    public function get(int $id): Admin
    {
        return $this->admins->findById($id) ?? throw new NotFound('Admin', $id);
    }

    /**
     * @return Page<Admin>
     */
    public function list(PageRequest $request): Page
    {
        return $this->admins->paginate($request);
    }

    private function assertKeepsAdministrator(Admin $admin, ?AdminRole $newRole): void
    {
        if (AdminRole::Administrator === $admin->role()
            && AdminRole::Administrator !== $newRole
            && $this->admins->countByRole(AdminRole::Administrator) <= 1) {
            throw new DomainConflict('last_administrator', 'The site must keep at least one administrator.');
        }
    }
}
