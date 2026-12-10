<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Application\Exception\NotFound;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\User\Domain\Model\User;
use App\User\Domain\UserAccessTokenRepository;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;

/**
 * Site users as seen by the administration: viewing and blocking. Blocking signs the user out everywhere.
 */
final readonly class UserManagement
{
    public function __construct(
        private UserRepository $users,
        private UserAccessTokenRepository $tokens,
        private TransactionManager $transactions,
        private ClockInterface $clock,
    ) {
    }

    public function block(int $id): User
    {
        $user = $this->get($id);

        $this->transactions->transactional(function () use ($user): void {
            $user->block($this->clock->now());
            $this->tokens->removeAllOfUser($user);
        });

        return $user;
    }

    public function unblock(int $id): User
    {
        $user = $this->get($id);
        $user->unblock($this->clock->now());
        $this->users->save($user);

        return $user;
    }

    public function get(int $id): User
    {
        return $this->users->findById($id) ?? throw new NotFound('User', $id);
    }

    /**
     * @return Page<User>
     */
    public function list(PageRequest $request, ?string $emailSearch): Page
    {
        return $this->users->paginate($request, $emailSearch);
    }
}
