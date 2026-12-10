<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Expiration\ExpireEndedPlacements;
use App\Catalog\Domain\PlacementRepository;
use App\Catalog\Presentation\Scheduler\ExpireEndedPlacementsMessage;
use App\Shared\Application\Cache\Cache;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;

final class PlacementExpirationTest extends CatalogAdminTestCase
{
    public function testDisablesOnlyEndedPlacementsAndRefreshesCatalog(): void
    {
        $gameId = $this->createGame();
        $upcoming = $this->createGroup($gameId, 'upcoming');
        $popular = $this->createGroup($gameId, 'popular');
        $serverId = $this->createServer($gameId);
        $ended = $this->placement($serverId, $upcoming);
        $kept = $this->placement($serverId, $popular);

        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertSame([1, 1], $this->serversPerGroup(), 'Catalog is cached with both placements.');

        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 minute' WHERE id = ?", [$ended]);
        $disabled = static::getContainer()->get(ExpireEndedPlacements::class)->run();

        self::assertSame(1, $disabled);
        self::assertSame('disabled', $this->placementStatus($ended));
        self::assertSame('active', $this->placementStatus($kept));

        $this->request('GET', '/api/v1/games/lineage-2/catalog');
        self::assertSame([0, 1], $this->serversPerGroup(), 'Cache of the game was invalidated.');

        $this->admin('GET', '/api/v1/admin/placements?status=disabled');
        self::assertSame([$ended], array_column($this->data(), 'id'), 'Disabled placement stays in the history.');
    }

    public function testProcessesAllBatches(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);

        for ($i = 1; $i <= 5; ++$i) {
            $this->placement($this->createServer($gameId, 'Server '.$i), $groupId);
        }

        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 minute'");
        $container = static::getContainer();
        $job = new ExpireEndedPlacements(
            $container->get(PlacementRepository::class),
            $container->get(Cache::class),
            $container->get(ClockInterface::class),
            new NullLogger(),
            2,
        );

        self::assertSame(5, $job->run());
        self::assertSame([], $this->connection()->fetchFirstColumn("SELECT id FROM placements WHERE status = 'active'"));
    }

    public function testRunsFromSchedulerMessageAndCommand(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);
        $first = $this->placement($this->createServer($gameId, 'First'), $groupId);
        $second = $this->placement($this->createServer($gameId, 'Second'), $groupId);

        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 minute' WHERE id = ?", [$first]);
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new ExpireEndedPlacementsMessage());
        self::assertSame('disabled', $this->placementStatus($first));

        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 minute' WHERE id = ?", [$second]);
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:placements:expire'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Disabled placements: 1.', $tester->getDisplay());
        self::assertSame('disabled', $this->placementStatus($second));
    }

    private function placement(int $serverId, int $groupId): int
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }

    private function placementStatus(int $placementId): mixed
    {
        return $this->connection()->fetchOne('SELECT status FROM placements WHERE id = ?', [$placementId]);
    }

    /**
     * @return list<int>
     */
    private function serversPerGroup(): array
    {
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups);

        return array_values(array_map(
            static fn (mixed $group): int => \is_array($group) && \is_array($group['servers'] ?? null) ? \count($group['servers']) : -1,
            $groups,
        ));
    }
}
