<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\CollectionSwitches;
use App\ContentCollection\Application\ContentCollector;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\CollectionSections;
use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\CollectionSwitchRepository;
use App\Shared\Application\Transaction\TransactionManager;
use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use PHPUnit\Framework\Attributes\Before;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

abstract class ContentCollectionTestCase extends CatalogAdminTestCase
{
    use ClockSensitiveTrait;

    protected MockClock $clock;

    /**
     * After the hook of the trait that restores the real clock before every test.
     */
    #[Before(-10)]
    protected function freezeTime(): void
    {
        $clock = self::mockTime('2026-12-15 09:00:00+00:00');
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;
    }

    protected function switchOn(string ...$codes): void
    {
        foreach ($codes as $code) {
            $this->setSwitch($code, true);
        }
    }

    protected function switchOff(string ...$codes): void
    {
        foreach ($codes as $code) {
            $this->setSwitch($code, false);
        }
    }

    /**
     * The collector of the application with the given sections instead of the registered ones.
     *
     * @param list<CollectionSection> $sections
     */
    protected function collector(array $sections): ContentCollector
    {
        $container = static::getContainer();
        $registry = new CollectionSections($sections);

        return new ContentCollector(
            $registry,
            new CollectionSwitches($container->get(CollectionSwitchRepository::class), $registry, $this->clock, new NullLogger()),
            $container->get(CollectionRunRepository::class),
            $container->get(TransactionManager::class),
            $this->clock,
            new NullLogger(),
        );
    }

    /**
     * Value at a path of nested arrays, for example of a decoded response.
     *
     * @param array<mixed> $data
     */
    protected function at(array $data, string|int ...$path): mixed
    {
        $value = $data;

        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @return array<string, mixed> the run row
     */
    protected function runRow(int $id): array
    {
        $row = $this->connection()->fetchAssociative('SELECT * FROM content_collection_runs WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return $row;
    }

    private function setSwitch(string $code, bool $enabled): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO content_collection_switches (code, enabled, updated_at) VALUES (?, ?, NOW())
                ON CONFLICT (code) DO UPDATE SET enabled = EXCLUDED.enabled',
            [$code, $enabled ? 'true' : 'false'],
        );
    }
}
