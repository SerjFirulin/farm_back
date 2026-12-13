<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\AdminSignInFailureLog;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Records of failed sign-ins keep client addresses and emails, so they are kept only for a limited time (T-106).
 */
final readonly class AdminSignInFailureRetention
{
    private \DateInterval $retention;

    public function __construct(
        private AdminSignInFailureLog $failureLog,
        private ClockInterface $clock,
        #[Autowire(param: 'app.admin_sign_in_failure_retention')]
        string $retention,
    ) {
        $this->retention = new \DateInterval($retention);
    }

    /**
     * @return int number of removed records
     */
    public function removeExpired(): int
    {
        return $this->failureLog->removeOccurredBefore($this->clock->now()->sub($this->retention));
    }
}
