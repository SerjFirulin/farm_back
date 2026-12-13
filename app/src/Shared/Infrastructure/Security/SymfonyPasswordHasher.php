<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Application\Security\PasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Contracts\Cache\CacheInterface;

final readonly class SymfonyPasswordHasher implements PasswordHasher
{
    /** Hasher name configured under security.password_hashers. */
    private const string HASHER_NAME = 'app';

    /**
     * The dummy hash is cached: computing it on every request would add a second hashing to a login
     * with an unknown email. It is regenerated when the hasher algorithm or parameters change.
     */
    private const string DUMMY_HASH_CACHE_KEY = 'security.dummy_password_hash';

    private PasswordHasherInterface $hasher;

    public function __construct(
        PasswordHasherFactoryInterface $hasherFactory,
        private CacheInterface $cache,
    ) {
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

    public function dummyHash(): string
    {
        $hash = $this->cache->get(self::DUMMY_HASH_CACHE_KEY, $this->hashRandomPassword(...));

        if (!$this->hasher->needsRehash($hash)) {
            return $hash;
        }

        $this->cache->delete(self::DUMMY_HASH_CACHE_KEY);

        return $this->cache->get(self::DUMMY_HASH_CACHE_KEY, $this->hashRandomPassword(...));
    }

    private function hashRandomPassword(): string
    {
        return $this->hasher->hash(bin2hex(random_bytes(16)));
    }
}
