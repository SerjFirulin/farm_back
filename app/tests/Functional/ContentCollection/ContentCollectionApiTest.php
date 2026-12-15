<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemReason;
use App\ContentCollection\Domain\Model\RunTrigger;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Domain\Model\SectionResult;
use App\Tests\Support\ScriptedCollectionSection;

/**
 * Admin API of the screen "Сбор контента" by the contract of T-165.
 */
final class ContentCollectionApiTest extends ContentCollectionTestCase
{
    private const array CSRF = ['X-CSRF-Protection' => '1'];

    public function testOnlyAdministratorReachesTheScreen(): void
    {
        $this->switchOn('all', 'servers_cs2');
        $routes = [
            ['GET', '/api/v1/admin/content-collection'],
            ['POST', '/api/v1/admin/content-collection/enable'],
            ['POST', '/api/v1/admin/content-collection/disable'],
            ['POST', '/api/v1/admin/content-collection/sections/servers_cs2/enable'],
            ['POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable'],
            ['GET', '/api/v1/admin/content-collection/runs'],
            ['GET', '/api/v1/admin/content-collection/runs/1'],
        ];

        foreach ($routes as [$method, $path]) {
            $this->request($method, $path);
            self::assertResponseStatusCodeSame(401, $method.' '.$path);

            $this->admin($method, $path);
            self::assertResponseStatusCodeSame(403, $method.' '.$path);
            self::assertSame('forbidden', $this->errorCode());
        }

        self::assertSame(['all' => true, 'servers_cs2' => true], $this->switches(), 'Rejected calls change nothing.');
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM admin_action_log'));
    }

    public function testStateWithScheduleAndSections(): void
    {
        $this->switchOn('all', 'servers_cs2');
        $token = $this->administratorToken();

        $this->request('GET', '/api/v1/admin/content-collection', token: $token);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSame([
            'enabled' => true,
            'schedule' => ['times' => ['00:00', '06:00', '12:00', '18:00'], 'timezone' => 'Europe/Moscow'],
            'next_run_at' => '2026-12-15T15:00:00+00:00',
            'running_run' => null,
            'sections' => [[
                'code' => 'servers_cs2',
                'name' => 'Серверы CS2',
                'source' => 'monitoringcs2.com',
                'position' => 1,
                'enabled' => true,
                'limit_per_run' => 5,
                'next_run_at' => '2026-12-15T15:00:00+00:00',
                'last_run' => null,
            ]],
        ], $this->data());
    }

    public function testSwitchesChangeStateAndAreLoggedByPath(): void
    {
        $this->switchOn('all', 'servers_cs2');
        $token = $this->administratorToken();

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame([false, null], [$this->at($this->data(), 'sections', 0, 'enabled'), $this->at($this->data(), 'sections', 0, 'next_run_at')]);

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable', token: $token);
        self::assertResponseIsSuccessful('Repeating is not an error.');

        $this->request('POST', '/api/v1/admin/content-collection/disable', token: $token);
        self::assertSame([false, null], [$this->data()['enabled'], $this->data()['next_run_at']]);

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/enable', token: $token);
        self::assertSame([false, true, null], [$this->data()['enabled'], $this->at($this->data(), 'sections', 0, 'enabled'), $this->at($this->data(), 'sections', 0, 'next_run_at')]);

        $this->request('POST', '/api/v1/admin/content-collection/enable', token: $token);
        self::assertSame(['2026-12-15T15:00:00+00:00', '2026-12-15T15:00:00+00:00'], [$this->data()['next_run_at'], $this->at($this->data(), 'sections', 0, 'next_run_at')]);

        self::assertSame(['all' => true, 'servers_cs2' => true], $this->switches());
        self::assertSame([
            ['POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable', 200],
            ['POST', '/api/v1/admin/content-collection/sections/servers_cs2/disable', 200],
            ['POST', '/api/v1/admin/content-collection/disable', 200],
            ['POST', '/api/v1/admin/content-collection/sections/servers_cs2/enable', 200],
            ['POST', '/api/v1/admin/content-collection/enable', 200],
        ], $this->connection()->fetchAllNumeric('SELECT method, path, status_code FROM admin_action_log ORDER BY id'));
    }

    public function testSwitchWithoutRecordIsCreatedAndUnknownSectionIsNotFound(): void
    {
        $token = $this->administratorToken();

        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertSame([false, null, false], [$this->data()['enabled'], $this->data()['next_run_at'], $this->at($this->data(), 'sections', 0, 'enabled')]);

        $this->request('POST', '/api/v1/admin/content-collection/sections/servers_cs2/enable', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['servers_cs2' => true], $this->switches());

        foreach (['/sections/servers_l2/enable', '/sections/all/disable', '/sections/Bad-Code/enable', '/runs/1', '/runs/abc'] as $path) {
            $this->request(str_starts_with($path, '/runs') ? 'GET' : 'POST', '/api/v1/admin/content-collection'.$path, token: $token);
            self::assertResponseStatusCodeSame(404, $path);
            self::assertSame('not_found', $this->errorCode());
        }

        self::assertSame(['servers_cs2' => true], $this->switches());
    }

    public function testChangesByCookieNeedTheCsrfHeader(): void
    {
        $this->switchOn('all', 'servers_cs2');
        $this->administratorToken('cookie@example.com');
        $this->request('POST', '/api/v1/admin/auth/session', ['email' => 'cookie@example.com', 'password' => 'admin-password'], headers: self::CSRF);
        self::assertResponseStatusCodeSame(204);

        $this->request('POST', '/api/v1/admin/content-collection/disable');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf_check_failed', $this->errorCode());
        self::assertSame(['all' => true, 'servers_cs2' => true], $this->switches());

        $this->request('POST', '/api/v1/admin/content-collection/disable', headers: self::CSRF);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->data()['enabled']);
    }

    public function testRunsListAndDetails(): void
    {
        $this->switchOn('all', 'servers_cs2', 'news_test');
        $token = $this->administratorToken();
        $servers = new ScriptedCollectionSection('servers_cs2', 1, static fn (): SectionResult => SectionResult::ok(3, [
            CollectedItem::added('Example Public #1', '185.10.20.30:27015', 'https://monitoringcs2.com/server/1', EntityRef::server(812)),
            CollectedItem::skipped(new ItemReason('already_in_catalog', 'Уже в каталоге: сервер с тем же адресом ip:port'), '<b>Retake</b>', '185.10.20.31:27015', 'https://monitoringcs2.com/server/2', EntityRef::server(640)),
            CollectedItem::skipped(new ItemReason('invalid_data', 'Неполные или неверные данные источника'), null, 'not-a-uuid', null),
        ]));
        $news = new ScriptedCollectionSection('news_test', 2, static fn (): SectionResult => SectionResult::failed(SectionReason::sourceHttpError(), 'example.test answered with HTTP 503.'));
        $collector = $this->collector([$servers, $news]);

        $first = $collector->collect(RunTrigger::Schedule, false);
        $this->clock->sleep(3600);
        $second = $collector->collect(RunTrigger::Manual, true, ['news_test']);

        $this->request('GET', '/api/v1/admin/content-collection/runs?per_page=1', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['page' => 1, 'per_page' => 1, 'total' => 2], $this->json()['meta']);
        self::assertSame([
            'id' => $second->id(),
            'started_at' => '2026-12-15T10:00:00+00:00',
            'finished_at' => '2026-12-15T10:00:00+00:00',
            'duration_seconds' => 0,
            'trigger' => 'manual',
            'dry_run' => true,
            'status' => 'failed',
            'reason' => null,
            'reason_text' => null,
            'blocking_run_id' => null,
            'added' => 0,
            'skipped' => 0,
            'sections' => [[
                'code' => 'news_test',
                'name' => 'Раздел news_test',
                'status' => 'failed',
                'reason' => 'source_http_error',
                'reason_text' => 'Источник ответил ошибкой',
                'added' => 0,
                'skipped' => 0,
            ]],
        ], $this->first());

        $this->request('GET', '/api/v1/admin/content-collection/runs?status=partial', token: $token);
        self::assertSame([$first->id()], array_column($this->data(), 'id'));

        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$first->id(), token: $token);
        self::assertResponseIsSuccessful();
        $run = $this->data();
        self::assertSame(['partial', 1, 2], [$run['status'], $run['added'], $run['skipped']]);
        self::assertSame([
            'code' => 'servers_cs2',
            'name' => 'Раздел servers_cs2',
            'status' => 'ok',
            'reason' => null,
            'reason_text' => null,
            'detail' => null,
            'started_at' => '2026-12-15T09:00:00+00:00',
            'finished_at' => '2026-12-15T09:00:00+00:00',
            'received' => 3,
            'added' => 1,
            'skipped' => 2,
            'skipped_by_reason' => ['already_in_catalog' => 1, 'invalid_data' => 1],
            'items' => [
                [
                    'outcome' => 'added',
                    'reason' => null,
                    'reason_text' => null,
                    'title' => 'Example Public #1',
                    'subtitle' => '185.10.20.30:27015',
                    'source_url' => 'https://monitoringcs2.com/server/1',
                    'entity' => ['type' => 'server', 'id' => 812, 'admin_path' => '/admin/servers?id=812'],
                ],
                [
                    'outcome' => 'skipped',
                    'reason' => 'already_in_catalog',
                    'reason_text' => 'Уже в каталоге: сервер с тем же адресом ip:port',
                    'title' => '<b>Retake</b>',
                    'subtitle' => '185.10.20.31:27015',
                    'source_url' => 'https://monitoringcs2.com/server/2',
                    'entity' => ['type' => 'server', 'id' => 640, 'admin_path' => '/admin/servers?id=640'],
                ],
                [
                    'outcome' => 'skipped',
                    'reason' => 'invalid_data',
                    'reason_text' => 'Неполные или неверные данные источника',
                    'title' => null,
                    'subtitle' => 'not-a-uuid',
                    'source_url' => null,
                    'entity' => null,
                ],
            ],
        ], $this->at($run, 'sections', 0));
        self::assertSame(['failed', 'source_http_error', 'example.test answered with HTTP 503.', null], [
            $this->at($run, 'sections', 1, 'status'), $this->at($run, 'sections', 1, 'reason'), $this->at($run, 'sections', 1, 'detail'), $this->at($run, 'sections', 1, 'received'),
        ]);
        self::assertStringContainsString('"skipped_by_reason":{}', (string) $this->client->getResponse()->getContent(), 'An empty map is a JSON object.');

        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertSame([
            'run_id' => $first->id(),
            'started_at' => '2026-12-15T09:00:00+00:00',
            'finished_at' => '2026-12-15T09:00:00+00:00',
            'status' => 'ok',
            'reason' => null,
            'reason_text' => null,
            'added' => 1,
            'skipped' => 2,
        ], $this->at($this->data(), 'sections', 0, 'last_run'), 'The last run of a section is the newest one where it was executed.');
    }

    public function testRunningAndSkippedRunsOnTheScreen(): void
    {
        $this->switchOn('all', 'alpha');
        $token = $this->administratorToken();
        $this->connection()->executeStatement("INSERT INTO content_collection_runs (started_at, triggered_by, dry_run, status) VALUES ('2026-12-15 08:55:00', 'schedule', false, 'running')");
        $outerId = (int) $this->connection()->lastInsertId();

        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertSame(['id' => $outerId, 'started_at' => '2026-12-15T08:55:00+00:00', 'trigger' => 'schedule', 'dry_run' => false], $this->data()['running_run']);

        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$outerId, token: $token);
        self::assertSame(['running', null, null, null], [$this->data()['status'], $this->data()['finished_at'], $this->data()['duration_seconds'], $this->data()['reason']]);

        $inner = $this->collector([new ScriptedCollectionSection('alpha', 1, static fn (): SectionResult => SectionResult::ok(0, []))])->collect(RunTrigger::Manual, false);

        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$inner->id(), token: $token);
        self::assertSame(
            ['skipped', 'already_running', \sprintf('Пропущен: идёт запуск №%d', $outerId), $outerId, []],
            [$this->data()['status'], $this->data()['reason'], $this->data()['reason_text'], $this->data()['blocking_run_id'], $this->data()['sections']],
        );

        $this->clock->sleep(30 * 60);
        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertNull($this->data()['running_run'], 'A run older than 30 minutes is not shown as running.');
    }

    public function testListQueryIsValidated(): void
    {
        $token = $this->administratorToken();

        foreach (['status=done' => 'status', 'page=0' => 'page', 'per_page=101' => 'per_page'] as $query => $field) {
            $this->request('GET', '/api/v1/admin/content-collection/runs?'.$query, token: $token);
            self::assertResponseStatusCodeSame(422, $query);
            self::assertSame([$field], $this->violationFields());
        }
    }

    /**
     * @return array<string, bool>
     */
    private function switches(): array
    {
        $result = [];

        foreach ($this->connection()->fetchAllNumeric('SELECT code, enabled FROM content_collection_switches ORDER BY code') as [$code, $enabled]) {
            self::assertIsString($code);
            $result[$code] = (bool) $enabled;
        }

        return $result;
    }
}
