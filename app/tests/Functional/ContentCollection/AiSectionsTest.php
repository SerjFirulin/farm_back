<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\Ai\AiPrompt;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\AiTextClient;
use App\ContentCollection\Application\Feed\FeedFetcher;
use App\ContentCollection\Application\Feed\FeedSourceException;
use App\ContentCollection\Domain\Model\SectionReason;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The sections "news" and "leagues" with the settings of the environment (T-166, К3.2, К4.1, К5.1; contract, 2.2, 3.1, 6, 7):
 * without a key or with wrong settings they read nothing and send nothing, CS2 servers are collected as before;
 * the key is never shown. Feeds and the AI service are replaced: no request leaves the test.
 */
final class AiSectionsTest extends ContentCollectionTestCase implements FeedFetcher, AiTextClient
{
    private const string KEY = 'sk-ant-test-0123456789-SECRET';

    private const array VARIABLES = [
        'CONTENT_AI_API_KEY', 'CONTENT_AI_MODEL', 'CONTENT_AI_BASE_URL', 'CONTENT_AI_MAX_OUTPUT_TOKENS', 'CONTENT_AI_CALLS_PER_RUN',
        'CONTENT_AI_CALLS_PER_DAY', 'CONTENT_NEWS_PER_RUN', 'CONTENT_NEWS_PER_GAME_DAY', 'CONTENT_SOURCES_STUB_URL',
    ];

    /** @var list<string> feeds requested */
    private array $feedRequests = [];

    /** @var array<string, FeedSourceException> url => failure */
    private array $feedFailures = [];

    private int $aiRequests = 0;

    protected function tearDown(): void
    {
        foreach (self::VARIABLES as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        parent::tearDown();
    }

    public function fetch(string $url, float $timeoutSeconds): string
    {
        $this->feedRequests[] = $url;

        if (isset($this->feedFailures[$url])) {
            throw $this->feedFailures[$url];
        }

        if (str_contains($url, 't.me')) {
            return '<div class="tgme_widget_message" data-post="Lineage2Russia/7"><div class="tgme_widget_message_text js-message_text">Обновление сервера</div>'
                .'<a class="tgme_widget_message_date"><time datetime="2026-12-14T09:00:00+00:00"></time></a></div>';
        }

        return '<rss><channel><item><title>Patch notes</title><guid>https://store.steampowered.com/news/app/1/view/11</guid>'
            .'<pubDate>Mon, 14 Dec 2026 09:00:00 +0000</pubDate><description>Text of the patch</description></item></channel></rss>';
    }

    public function send(AiSettings $settings, AiPrompt $prompt, float $timeoutSeconds): never
    {
        ++$this->aiRequests;

        throw new \LogicException('No request to the AI service is expected here.');
    }

    public function testWithoutKeyNewsAndLeaguesAreSkippedWithoutRequestsAndServersAreCollected(): void
    {
        $this->switchOn('all', 'servers_cs2', 'news', 'leagues');

        $run = $this->collect(['--dry-run' => true]);

        self::assertSame(['partial', 'servers_cs2', 'failed', 'catalog_not_ready'], [$run['status'], $this->at($run, 'sections', 0, 'code'), $this->at($run, 'sections', 0, 'status'), $this->at($run, 'sections', 0, 'reason')], 'Servers are executed (the test catalog has no game cs2), skipped sections are no error.');

        foreach ([1 => 'news', 2 => 'leagues'] as $index => $code) {
            self::assertSame([$code, 'skipped', 'ai_key_missing', 'Нет ключа ИИ-сервиса: раздел не работает. Ключ задаёт бизнес в настройках сервера', null, null, [], []], [
                $this->at($run, 'sections', $index, 'code'),
                $this->at($run, 'sections', $index, 'status'),
                $this->at($run, 'sections', $index, 'reason'),
                $this->at($run, 'sections', $index, 'reason_text'),
                $this->at($run, 'sections', $index, 'detail'),
                $this->at($run, 'sections', $index, 'received'),
                $this->at($run, 'sections', $index, 'items'),
                $this->at($run, 'sections', $index, 'warnings'),
            ]);
        }

        self::assertSame([[], 0], [$this->feedRequests, $this->aiRequests], 'Neither the feeds nor the AI service are requested.');
    }

    public function testWrongSettingsFailTheSectionsByTheNamesOfTheVariables(): void
    {
        $this->environment(['CONTENT_AI_API_KEY' => self::KEY, 'CONTENT_AI_CALLS_PER_RUN' => '99', 'CONTENT_AI_BASE_URL' => 'http://ai-stub:8080/v1']);
        $this->switchOn('all', 'news', 'leagues');

        $run = $this->collect(['--section' => ['news', 'leagues']]);

        self::assertSame('failed', $run['status']);
        $detail = 'CONTENT_AI_BASE_URL must be http(s)://host[:port] without a path, query or login. CONTENT_AI_CALLS_PER_RUN must be an integer from 1 to 50.';

        foreach ([0, 1] as $index) {
            self::assertSame(['failed', 'ai_config_invalid', $detail], [$this->at($run, 'sections', $index, 'status'), $this->at($run, 'sections', $index, 'reason'), $this->at($run, 'sections', $index, 'detail')]);
        }

        self::assertSame([[], 0], [$this->feedRequests, $this->aiRequests]);

        $this->request('GET', '/api/v1/admin/content-collection', token: $this->administratorToken());
        self::assertSame([false, true, 'custom', 8], [$this->at($this->data(), 'ai', 'config_valid'), $this->at($this->data(), 'ai', 'key_configured'), $this->at($this->data(), 'ai', 'endpoint'), $this->at($this->data(), 'ai', 'calls_per_run')]);
        self::assertSame(['ai_config_invalid', $detail], [$this->at($this->data(), 'sections', 1, 'notice', 'reason'), $this->at($this->data(), 'sections', 1, 'notice', 'detail')]);
        self::assertNull($this->at($this->data(), 'sections', 0, 'notice'), 'Servers do not depend on the AI service.');
    }

    public function testWithKeyEveryFeedIsReadOncePerRunAndAFailedFeedIsAWarning(): void
    {
        $this->environment(['CONTENT_AI_API_KEY' => self::KEY]);
        $this->switchOn('all', 'news', 'leagues');
        $this->feedFailures['https://t.me/s/Lineage2Russia'] = new FeedSourceException('t.me request failed: timeout after 30 s.', SectionReason::sourceUnavailable());

        $run = $this->collect(['--section' => ['news', 'leagues'], '--dry-run' => true]);

        self::assertSame([
            'https://store.steampowered.com/feeds/news/app/2694490/',
            'https://store.steampowered.com/feeds/news/app/2344520/',
            'https://store.steampowered.com/feeds/news/app/899770/',
            'https://store.steampowered.com/feeds/news/app/730/',
            'https://t.me/s/Lineage2Russia',
        ], $this->feedRequests, 'Five requests for both sections.');
        self::assertSame(['ok', 4], [$this->at($run, 'sections', 0, 'status'), $this->at($run, 'sections', 0, 'received')]);
        self::assertSame([[
            'code' => 'feed_failed',
            'text' => 'Лента «Lineage 2 (Telegram)» не прочитана: Источник недоступен: нет ответа или истекло время ожидания',
            'detail' => 't.me request failed: timeout after 30 s.',
        ]], $this->at($run, 'sections', 0, 'warnings'));
        self::assertSame(['skipped', 'no_cards', null], [$this->at($run, 'sections', 1, 'status'), $this->at($run, 'sections', 1, 'reason'), $this->at($run, 'sections', 1, 'received')], 'The test catalog has no league card: leagues needs no feed.');
        self::assertSame(0, $this->aiRequests, 'A dry run never asks the AI service.');
    }

    public function testNoFeedReadFailsTheSection(): void
    {
        $this->environment(['CONTENT_AI_API_KEY' => self::KEY]);
        $this->switchOn('all', 'leagues');
        $gameId = $this->createGame('poe2');
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => 'poe2_new_league', 'title' => ['ru' => 'Лига'], 'display_mode' => 'cards']);
        $groupId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/servers', ['game_id' => $gameId, 'name' => 'Path of Exile 2', 'url' => 'https://pathofexile2.com']);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->intAt($this->data(), 'id'), $groupId, ['starts_at' => '2026-12-01T00:00:00+00:00']));
        self::assertResponseStatusCodeSame(201);
        $this->feedFailures['https://store.steampowered.com/feeds/news/app/2694490/'] = new FeedSourceException('store.steampowered.com answered with HTTP 503.', SectionReason::sourceHttpError());

        $run = $this->collect(['--section' => ['leagues']]);

        self::assertSame(['failed', 'all_sources_failed', 'Ни одна лента не прочитана, подробности в предупреждениях'], [
            $this->at($run, 'sections', 0, 'status'), $this->at($run, 'sections', 0, 'reason'), $this->at($run, 'sections', 0, 'reason_text'),
        ]);
        $warnings = $this->at($run, 'sections', 0, 'warnings');
        self::assertIsArray($warnings);
        self::assertSame(['card_not_found', 'card_not_found', 'feed_failed'], array_column($warnings, 'code'), 'Only the feed of the game with a card is read.');
        self::assertSame(['https://store.steampowered.com/feeds/news/app/2694490/'], $this->feedRequests);
    }

    public function testTheKeyIsNeverShown(): void
    {
        $this->environment(['CONTENT_AI_API_KEY' => self::KEY]);
        $this->switchOn('all', 'news', 'leagues');

        $collect = $this->tester('app:content:collect');
        $this->replaceSources();
        self::assertSame(Command::SUCCESS, $collect->execute(['--section' => ['news'], '--format' => 'json']));
        $this->replaceSources();
        $collect->execute(['--section' => ['leagues']]);
        $status = $this->tester('app:content:status');
        $status->execute([]);

        $token = $this->administratorToken();
        $this->request('GET', '/api/v1/admin/content-collection', token: $token);
        $state = (string) $this->client->getResponse()->getContent();
        $this->request('GET', '/api/v1/admin/content-collection/runs', token: $token);
        $runs = (string) $this->client->getResponse()->getContent();
        $this->request('GET', '/api/v1/admin/content-collection/runs/1', token: $token);
        $details = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('"key_configured":true', $state);
        self::assertStringContainsString('key set: yes', $status->getDisplay());

        foreach ([$collect->getDisplay(), $status->getDisplay(), $state, $runs, $details, json_encode($this->connection()->fetchAllAssociative('SELECT * FROM content_collection_run_sections'))] as $output) {
            self::assertStringNotContainsString(self::KEY, (string) $output);
            self::assertStringNotContainsString(substr(self::KEY, 0, 12), (string) $output, 'Not even a part of it.');
        }
    }

    /**
     * @param array<string, string> $variables
     */
    private function environment(array $variables): void
    {
        foreach ($variables as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }

        // Variables are read when the services are created: a new kernel takes them.
        static::ensureKernelShutdown();
        $this->client = static::createClient();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed> the run as in the admin API
     */
    private function collect(array $options = []): array
    {
        $tester = $this->tester('app:content:collect');
        $this->replaceSources();
        $tester->execute(['--format' => 'json', ...$options]);
        $run = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($run, $tester->getDisplay());

        return $run;
    }

    private function replaceSources(): void
    {
        $container = static::getContainer();

        if (!$container->initialized(FeedFetcher::class)) {
            $container->set(FeedFetcher::class, $this);
        }

        if (!$container->initialized(AiTextClient::class)) {
            $container->set(AiTextClient::class, $this);
        }
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find($name));
    }
}
