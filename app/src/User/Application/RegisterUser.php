<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Shared\Application\Security\PasswordHasher;
use App\User\Domain\Exception\EmailAlreadyRegistered;
use App\User\Domain\Model\User;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;

final readonly class RegisterUser
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwordHasher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws EmailAlreadyRegistered
     */
    public function register(string $email, #[\SensitiveParameter] string $plainPassword): User
    {
        $user = new User($email, $this->passwordHasher->hash($plainPassword), $this->clock->now());
        $this->users->add($user);

        return $user;
    }
}
