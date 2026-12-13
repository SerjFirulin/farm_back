<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Shared\Application\Security\SignInAttemptStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * At most one "account_limited" record per entered login per minute (T-106): while an account is delayed,
 * every rejected attempt would otherwise add a row to the log. The time of the last record is kept in the shared
 * sign-in attempt store, so parallel requests of all processes agree on it.
 */
final readonly class AccountLimitedRecordLimit
{
    private const string SCOPE = 'admin_account_limited_record';

    private const int INTERVAL_SECONDS = 60;

    public function __construct(
        private SignInAttemptStore $store,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /**
     * Returns true at most once per interval for the login and remembers that time.
     *
     * @param string $login normalized entered login, may be a mistyped password, so it is stored only as an HMAC
     */
    public function allowsRecord(string $login): bool
    {
        $now = (int) $this->clock->now()->format('Uv');
        $allowed = false;

        $this->store->change(
            self::SCOPE.':'.hash_hmac('sha256', self::SCOPE.':'.$login, $this->secret),
            static function (array $recorded) use ($now, &$allowed): ?array {
                $allowed = [] === $recorded || $now - max($recorded) >= self::INTERVAL_SECONDS * 1000;

                return $allowed ? [$now] : null;
            },
            self::INTERVAL_SECONDS,
        );

        return $allowed;
    }
}
