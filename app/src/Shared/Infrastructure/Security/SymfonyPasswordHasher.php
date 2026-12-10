<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Application\Security\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final readonly class SymfonyPasswordHasher implements PasswordHasher
{
    /** Hasher name configured under security.password_hashers. */
    private const string HASHER_NAME = 'app';

    private PasswordHasherInterface $hasher;

    public function __construct(PasswordHasherFactoryInterface $hasherFactory)
    {
        $this->hasher = $hasherFactory->getPasswordHasher(self::HASHER_NAME);
    }

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return $this->hasher->hash($plainPassword);
    }

    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool
    {
        return $this->hasher->verify($hash, $plainPassword);
    }
}
