<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\Presentation\Scheduler\RemoveExpiredAdminSignInFailuresMessage;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * T-106: records of failed sign-ins are kept for 90 days and removed by the daily job.
 */
final class AdminSignInFailureRetentionTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    public function testRemovesOnlyRecordsOlderThanNinetyDays(): void
    {
        self::mockTime('2026-12-13 03:00:00');

        $this->insertFailure('old@example.com', '2026-09-01 10:00:00');
        $this->insertFailure('expired@example.com', '2026-09-14 02:59:59');
        $this->insertFailure('boundary@example.com', '2026-09-14 03:00:00');
        $this->insertFailure('recent@example.com', '2026-12-13 02:59:00');

        static::getContainer()->get(MessageBusInterface::class)->dispatch(new RemoveExpiredAdminSignInFailuresMessage());

        self::assertSame(
            ['boundary@example.com', 'recent@example.com'],
            $this->connection()->fetchFirstColumn('SELECT email FROM admin_sign_in_failures ORDER BY occurred_at'),
        );
    }

    private function insertFailure(string $email, string $occurredAt): void
    {
        $this->connection()->insert('admin_sign_in_failures', [
            'reason' => 'invalid_credentials',
            'admin_id' => null,
            'email' => $email,
            'client_ip' => '203.0.113.1',
            'endpoint' => 'login',
            'occurred_at' => $occurredAt,
            'trusted_device' => 'false',
        ]);
    }
}
