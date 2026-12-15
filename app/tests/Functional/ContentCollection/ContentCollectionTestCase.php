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
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;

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

    /**
     * Signs the administrator in by the cookie admin_session, as the admin screens do (T-170).
     *
     * The application dates the cookie by the frozen clock, while the test browser drops a cookie by the real time:
     * the cookie would vanish once the real time passes the frozen time plus the session lifetime. So the browser
     * keeps the issued cookie as a session cookie; the lifetime of the session is still checked by the application.
     */
    protected function signInByCookie(string $email): void
    {
        $this->request('POST', '/api/v1/admin/auth/session', ['email' => $email, 'password' => 'admin-password'], headers: ['X-CSRF-Protection' => '1']);
        self::assertResponseStatusCodeSame(204);

        $issued = array_values(array_filter(
            $this->client->getResponse()->headers->getCookies(),
            static fn (Cookie $cookie): bool => 'admin_session' === $cookie->getName(),
        ));
        self::assertCount(1, $issued);
        $cookie = $issued[0];
        self::assertNotNull($cookie->getValue());

        $this->client->getCookieJar()->set(new BrowserCookie(
            $cookie->getName(),
            $cookie->getValue(),
            null,
            $cookie->getPath(),
            'localhost',
            $cookie->isSecure(),
            $cookie->isHttpOnly(),
            samesite: $cookie->getSameSite(),
        ));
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
