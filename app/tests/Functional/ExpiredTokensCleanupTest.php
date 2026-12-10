<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Model\AdminRole;
use App\Admin\Presentation\Scheduler\RemoveExpiredAdminTokensMessage;
use App\User\Presentation\Scheduler\RemoveExpiredUserTokensMessage;
use Symfony\Component\Messenger\MessageBusInterface;

final class ExpiredTokensCleanupTest extends ApiTestCase
{
    public function testRemovesOnlyExpiredTokens(): void
    {
        $this->request('POST', '/api/v1/auth/register', ['email' => 'player@example.com', 'password' => 'player-password']);
        static::getContainer()->get(CreateAdmin::class)->create('root@example.com', 'admin-password', AdminRole::Administrator);

        for ($i = 0; $i < 2; ++$i) {
            $this->request('POST', '/api/v1/auth/login', ['email' => 'player@example.com', 'password' => 'player-password']);
            $this->request('POST', '/api/v1/admin/auth/login', ['email' => 'root@example.com', 'password' => 'admin-password']);
        }

        $this->connection()->executeStatement("UPDATE user_access_tokens SET expires_at = NOW() - INTERVAL '1 second' WHERE id = 1");
        $this->connection()->executeStatement("UPDATE admin_access_tokens SET expires_at = NOW() - INTERVAL '1 second' WHERE id = 1");

        $bus = static::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new RemoveExpiredUserTokensMessage());
        $bus->dispatch(new RemoveExpiredAdminTokensMessage());

        self::assertSame([2], $this->connection()->fetchFirstColumn('SELECT id FROM user_access_tokens'));
        self::assertSame([2], $this->connection()->fetchFirstColumn('SELECT id FROM admin_access_tokens'));
    }
}
