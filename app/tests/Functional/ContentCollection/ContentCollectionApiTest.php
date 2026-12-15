<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\EntityRef;
use App\ContentCollection\Domain\Model\ItemChange;
use App\ContentCollection\Domain\Model\ItemOutcome;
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
            'ai' => [
                'provider' => 'anthropic',
                'model' => 'claude-haiku-5-5',
                'key_configured' => false,
                'endpoint' => 'default',
                'config_valid' => true,
                'calls_per_run' => 8,
                'calls_per_day' => 30,
                'max_output_tokens' => 4000,
                'calls_today' => 0,
            ],
            'sections' => [
                [
                    'code' => 'servers_cs2',
                    'name' => 'Серверы CS2',
                    'source' => 'monitoringcs2.com',
                    'position' => 1,
                    'enabled' => true,
                    'limit_per_run' => 5,
                    'next_run_at' => '2026-12-15T15:00:00+00:00',
                    'paused' => null,
                    'notice' => null,
                    'last_run' => null,
                ],
                [
                    'code' => 'news',
                    'name' => 'Новости',
                    'source' => 'RSS Steam (PoE 2, Diablo IV, Last Epoch, CS2), t.me/s/Lineage2Russia; пересказ — ИИ-сервис',
                    'position' => 2,
                    'enabled' => false,
                    'limit_per_run' => 5,
                    'next_run_at' => null,
                    'paused' => null,
                    'notice' => ['reason' => 'ai_key_missing', 'reason_text' => 'Нет ключа ИИ-сервиса: раздел не работает. Ключ задаёт бизнес в настройках сервера', 'detail' => null],
                    'last_run' => null,
                ],
                [
                    'code' => 'leagues',
                    'name' => 'Карточки лиг и сезонов',
                    'source' => 'RSS Steam (PoE 2, Diablo IV, Last Epoch); разбор — ИИ-сервис',
                    'position' => 3,
                    'enabled' => false,
                    'limit_per_run' => null,
                    'next_run_at' => null,
                    'paused' => null,
                    'notice' => ['reason' => 'ai_key_missing', 'reason_text' => 'Нет ключа ИИ-сервиса: раздел не работает. Ключ задаёт бизнес в настройках сервера', 'detail' => null],
                    'last_run' => null,
                ],
            ],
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
            'changed' => 0,
            'skipped' => 0,
            'sections' => [[
                'code' => 'news_test',
                'name' => 'Раздел news_test',
                'status' => 'failed',
                'reason' => 'source_http_error',
                'reason_text' => 'Источник ответил ошибкой',
                'added' => 0,
                'changed' => 0,
                'skipped' => 0,
                'received' => null,
                'warnings' => [],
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
            'known' => null,
            'added' => 1,
            'changed' => 0,
            'skipped' => 2,
            'skipped_by_reason' => ['already_in_catalog' => 1, 'invalid_data' => 1],
            'warnings' => [],
            'items' => [
                [
                    'outcome' => 'added',
                    'outcome_text' => 'Добавлен',
                    'reason' => null,
                    'reason_text' => null,
                    'title' => 'Example Public #1',
                    'subtitle' => '185.10.20.30:27015',
                    'source_url' => 'https://monitoringcs2.com/server/1',
                    'source_published_at' => null,
                    'entity' => ['type' => 'server', 'id' => 812, 'admin_path' => '/admin/servers?id=812', 'site_paths' => null],
                    'note' => null,
                    'attempts' => null,
                    'will_retry' => null,
                    'check' => null,
                    'changes' => null,
                    'warnings' => [],
                ],
                [
                    'outcome' => 'skipped',
                    'outcome_text' => 'Пропущен',
                    'reason' => 'already_in_catalog',
                    'reason_text' => 'Уже в каталоге: сервер с тем же адресом ip:port',
                    'title' => '<b>Retake</b>',
                    'subtitle' => '185.10.20.31:27015',
                    'source_url' => 'https://monitoringcs2.com/server/2',
                    'source_published_at' => null,
                    'entity' => ['type' => 'server', 'id' => 640, 'admin_path' => '/admin/servers?id=640', 'site_paths' => null],
                    'note' => null,
                    'attempts' => null,
                    'will_retry' => null,
                    'check' => null,
                    'changes' => null,
                    'warnings' => [],
                ],
                [
                    'outcome' => 'skipped',
                    'outcome_text' => 'Пропущен',
                    'reason' => 'invalid_data',
                    'reason_text' => 'Неполные или неверные данные источника',
                    'title' => null,
                    'subtitle' => 'not-a-uuid',
                    'source_url' => null,
                    'source_published_at' => null,
                    'entity' => null,
                    'note' => null,
                    'attempts' => null,
                    'will_retry' => null,
                    'check' => null,
                    'changes' => null,
                    'warnings' => [],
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
            'changed' => 0,
            'skipped' => 2,
            'received' => 3,
            'warnings' => [],
        ], $this->at($this->data(), 'sections', 0, 'last_run'), 'The last run of a section is the newest one where it was executed.');
    }

    public function testChangedRecordsWarningsAndKnownRecordsOfTheRun(): void
    {
        $this->switchOn('all', 'leagues');
        $token = $this->administratorToken();
        $leagues = new ScriptedCollectionSection('leagues', 1, static fn (): SectionResult => SectionResult::ok(30, [
            new CollectedItem(
                ItemOutcome::Changed,
                null,
                'Diablo IV Season 17 — What You Need to Know',
                'Diablo IV',
                'https://store.steampowered.com/news/app/2344520/view/519876543210987654',
                new EntityRef('server', 172, '/admin/servers?id=172', ['ru' => '/ru/games/diablo-4', 'en' => '/en/games/diablo-4']),
                'Изменена',
                new \DateTimeImmutable('2026-12-15T18:02:00+00:00'),
                "Note\u{0007}of the AI <b>service</b>",
                0,
                false,
                null,
                [
                    new ItemChange('opening_date', 'Дата открытия (МСК)', '2026-12-01', '2027-01-21'),
                    new ItemChange('description_ru', 'Описание RU', "🔥 Сезон 16\nСтрока бизнеса", "🔥 Сезон 17\r\nСтрока бизнеса"),
                ],
                [new CollectionWarning('no_news_for_league', 'Новости об этой лиге нет')],
            ),
            CollectedItem::skipped(new ItemReason('manual_value_differs', 'В карточке значение, введённое вручную'), 'Path of Exile 2: 0.5 League Launch Date', 'Path of Exile 2', null, willRetry: false),
        ], 26, [new CollectionWarning('card_not_found', 'Last Epoch: нет карточки лиги', null)]));

        $run = $this->collector([$leagues])->collect(RunTrigger::Schedule, false);

        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$run->id(), token: $token);
        self::assertSame([1, 1], [$this->data()['changed'], $this->data()['skipped']]);
        $section = $this->at($this->data(), 'sections', 0);
        self::assertIsArray($section);
        self::assertSame([30, 26, 0, 1, 1, ['manual_value_differs' => 1], [['code' => 'card_not_found', 'text' => 'Last Epoch: нет карточки лиги', 'detail' => null]]], [
            $section['received'], $section['known'], $section['added'], $section['changed'], $section['skipped'], $section['skipped_by_reason'], $section['warnings'],
        ]);
        self::assertSame([
            'outcome' => 'changed',
            'outcome_text' => 'Изменена',
            'reason' => null,
            'reason_text' => null,
            'title' => 'Diablo IV Season 17 — What You Need to Know',
            'subtitle' => 'Diablo IV',
            'source_url' => 'https://store.steampowered.com/news/app/2344520/view/519876543210987654',
            'source_published_at' => '2026-12-15T18:02:00+00:00',
            'entity' => ['type' => 'server', 'id' => 172, 'admin_path' => '/admin/servers?id=172', 'site_paths' => ['ru' => '/ru/games/diablo-4', 'en' => '/en/games/diablo-4']],
            'note' => 'Note of the AI <b>service</b>',
            'attempts' => 0,
            'will_retry' => false,
            'check' => null,
            'changes' => [
                ['field' => 'opening_date', 'label' => 'Дата открытия (МСК)', 'before' => '2026-12-01', 'after' => '2027-01-21'],
                ['field' => 'description_ru', 'label' => 'Описание RU', 'before' => "🔥 Сезон 16\nСтрока бизнеса", 'after' => "🔥 Сезон 17\nСтрока бизнеса"],
            ],
            'warnings' => [['code' => 'no_news_for_league', 'text' => 'Новости об этой лиге нет', 'detail' => null]],
        ], $this->at($section, 'items', 0), 'Texts stay plain: control characters are removed, markup is not interpreted.');
        self::assertSame(['Пропущен', false], [$this->at($section, 'items', 1, 'outcome_text'), $this->at($section, 'items', 1, 'will_retry')]);

        $this->request('GET', '/api/v1/admin/content-collection/runs', token: $token);
        self::assertSame([1, 30, [['code' => 'card_not_found', 'text' => 'Last Epoch: нет карточки лиги', 'detail' => null]]], [
            $this->at($this->first(), 'changed'), $this->at($this->first(), 'sections', 0, 'received'), $this->at($this->first(), 'sections', 0, 'warnings'),
        ]);

        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        self::assertSame([1, 30], [$this->at($this->data(), 'sections', 2, 'last_run', 'changed'), $this->at($this->data(), 'sections', 2, 'last_run', 'received')]);
    }

    public function testResultsOfRunsBeforeT166AreReadWithDefaults(): void
    {
        $token = $this->administratorToken();
        $this->connection()->executeStatement("INSERT INTO content_collection_runs (started_at, finished_at, triggered_by, dry_run, status) VALUES ('2026-12-15 08:00:00', '2026-12-15 08:00:04', 'schedule', false, 'ok')");
        $runId = (int) $this->connection()->lastInsertId();
        $this->connection()->insert('content_collection_run_sections', [
            'run_id' => $runId,
            'position' => 1,
            'code' => 'servers_cs2',
            'name' => 'Серверы CS2',
            'status' => 'ok',
            'added' => 1,
            'skipped' => 0,
            'received' => 1,
            'items' => '[{"outcome": "added", "reason": null, "reason_text": null, "title": "Old", "subtitle": null, "source_url": null, "entity": {"type": "server", "id": 5, "admin_path": "/admin/servers?id=5"}}]',
        ]);

        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$runId, token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame([0, null, []], [$this->at($this->data(), 'sections', 0, 'changed'), $this->at($this->data(), 'sections', 0, 'known'), $this->at($this->data(), 'sections', 0, 'warnings')]);
        self::assertSame(['Добавлен', null, null, []], [
            $this->at($this->data(), 'sections', 0, 'items', 0, 'outcome_text'),
            $this->at($this->data(), 'sections', 0, 'items', 0, 'entity', 'site_paths'),
            $this->at($this->data(), 'sections', 0, 'items', 0, 'attempts'),
            $this->at($this->data(), 'sections', 0, 'items', 0, 'warnings'),
        ]);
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
