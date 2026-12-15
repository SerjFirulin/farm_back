<?php

declare(strict_types=1);

namespace App\Tests\Functional\ContentCollection;

use App\ContentCollection\Application\Ai\AiExchange;
use App\ContentCollection\Application\Ai\AiPrompt;
use App\ContentCollection\Application\Ai\AiSettings;
use App\ContentCollection\Application\Ai\AiTextClient;
use App\ContentCollection\Application\Feed\FeedFetcher;
use App\ContentCollection\Application\Feed\FeedSourceException;
use App\ContentCollection\Domain\Model\AiCallResult;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Infrastructure\Ai\AnthropicMessagesClient;
use App\Tests\Unit\ContentCollection\NewsAnswerCheckTest;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Section "leagues" (T-166, К2, К3.1, К5; document analyst, 4; contract, 2.4, 2.5, 3.3, 3.5, 5.3, 5.4): the league block
 * of the section "news" or of its own request, the checks of the block, the changes of the card, values entered by hand
 * and one change in 24 hours. Feeds and the AI service are replaced: no request leaves the test.
 */
final class LeaguesSectionTest extends ContentCollectionTestCase implements FeedFetcher, AiTextClient
{
    private const string KEY = 'sk-ant-test-leagues-SECRET';
    private const string POE2 = 'https://store.steampowered.com/feeds/news/app/2694490/';
    private const string DIABLO4 = 'https://store.steampowered.com/feeds/news/app/2344520/';

    private const string POE2_RU = "🔥 Лига Dawn of the Hunt\nСтарт 12 декабря в 22:00 по Москве.\nБилды: https://exilesbase.com/poe2";
    private const string POE2_EN = "🔥 Dawn of the Hunt\nStarts on December 12 at 22:00 Moscow time.\nBuilds: https://exilesbase.com/poe2";

    /** @var array<string, string> feed address => body; other Steam feeds are empty */
    private array $feeds = [];

    /** @var array<string, list<AiExchange>> record address => answers in the order of requests */
    private array $answers = [];

    /** @var list<AiPrompt> */
    private array $prompts = [];

    /** @var list<string> */
    private array $feedRequests = [];

    protected function tearDown(): void
    {
        unset($_ENV['CONTENT_AI_API_KEY'], $_SERVER['CONTENT_AI_API_KEY']);
        putenv('CONTENT_AI_API_KEY');

        parent::tearDown();
    }

    public function fetch(string $url, float $timeoutSeconds): string
    {
        $this->feedRequests[] = $url;

        if (\array_key_exists($url, $this->feeds)) {
            return $this->feeds[$url];
        }

        if (str_contains($url, 't.me')) {
            throw new FeedSourceException('t.me is not prepared in this test.', SectionReason::sourceUnavailable());
        }

        return '<rss><channel></channel></rss>';
    }

    public function send(AiSettings $settings, AiPrompt $prompt, float $timeoutSeconds): AiExchange
    {
        $this->prompts[] = $prompt;
        self::assertSame(1, preg_match('/^source_url: (\S+)$/m', $prompt->user, $match));

        return array_shift($this->answers[$match[1]]) ?? throw new \LogicException('No answer is prepared for '.$match[1]);
    }

    public function testANewLeagueChangesDateTimeAndDescriptionByTheBlockOfTheNewsAndNothingElse(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $before = $this->cardRow($serverId);
        $url = self::steamUrl(2694490, 2001);
        $this->feeds[self::POE2] = self::rss(2694490, [[2001, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00']]);
        $this->answers[$url] = [new AiExchange(AiCallResult::Answered, NewsAnswerCheckTest::answer(['league' => self::newLeague()]), 200)];
        $this->clock->modify('2026-12-15 09:05:00+00:00');

        $run = $this->collect(['news', 'leagues']);

        self::assertCount(1, $this->prompts, 'The section takes the block the section "news" got: no second request.');
        self::assertSame(['ok', 1, 0, 0, 1, 1, ['card_not_found', 'card_not_found']], [
            $this->at($run, 'sections', 1, 'status'), $this->at($run, 'sections', 1, 'changed'), $this->at($run, 'sections', 1, 'skipped'),
            $this->at($run, 'sections', 1, 'known'), $this->at($run, 'sections', 1, 'received'), $run['changed'], array_column($this->warnings($run, 1), 'code'),
        ]);
        $item = $this->at($run, 'sections', 1, 'items', 0);
        self::assertIsArray($item);
        self::assertSame([
            'outcome' => 'changed', 'outcome_text' => 'Изменена', 'reason' => null, 'title' => 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement',
            'subtitle' => 'Path of Exile 2', 'source_url' => $url, 'source_published_at' => '2026-12-14T18:00:00+00:00',
            'entity' => ['type' => 'server', 'id' => $serverId, 'admin_path' => '/admin/servers?id='.$serverId, 'site_paths' => ['ru' => '/ru/games/poe2', 'en' => '/en/games/poe2']],
            'attempts' => 0, 'will_retry' => false, 'check' => null, 'warnings' => [],
        ], array_intersect_key($item, array_flip(['outcome', 'outcome_text', 'reason', 'title', 'subtitle', 'source_url', 'source_published_at', 'entity', 'attempts', 'will_retry', 'check', 'warnings'])));
        self::assertSame([
            ['field' => 'opening_date', 'label' => 'Дата открытия (МСК)', 'before' => '2026-12-12', 'after' => '2027-01-16'],
            ['field' => 'opening_time', 'label' => 'Время открытия (МСК)', 'before' => '22:00', 'after' => '00:00'],
            ['field' => 'description_ru', 'label' => 'Описание RU', 'before' => self::POE2_RU, 'after' => self::ruDescription()],
            ['field' => 'description_en', 'label' => 'Описание EN', 'before' => self::POE2_EN, 'after' => self::enDescription()],
        ], $item['changes'], '13:00 PST is 21:00 UTC, 00:00 the next day in Moscow.');

        $after = $this->cardRow($serverId);
        self::assertSame(['2027-01-16', '00:00:00'], [$after['opening_date'], $after['opening_time']]);
        self::assertEquals(['ru' => self::ruDescription(), 'en' => self::enDescription()], json_decode(self::string($after['description']), true));
        self::assertSame(
            [$before['name'], $before['url'], $before['is_vip'], $before['is_active'], $before['logo_id'], $before['likes_count'], $before['game_id']],
            [$after['name'], $after['url'], $after['is_vip'], $after['is_active'], $after['logo_id'], $after['likes_count'], $after['game_id']],
            'Name, link, VIP, activity, logo and likes are never changed.',
        );
        self::assertNotSame($before['updated_at'], $after['updated_at']);
        self::assertSame(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM placements WHERE server_id = ?', [$serverId]), 'The placement stays.');
        self::assertStringContainsString('https://exilesbase.com/poe2', self::string($after['description']), 'The link of the business is kept.');

        $again = $this->collect(['news', 'leagues']);
        self::assertSame([1, [], 1], [$this->at($again, 'sections', 1, 'known'), $this->at($again, 'sections', 1, 'items'), \count($this->prompts)]);
    }

    public function testTheSameLeagueWithTheSameStartLeavesTheCardAsItIs(): void
    {
        $this->start();
        $serverId = $this->createCard('diablo-4', 'diablo_4_season', [
            'ru' => "🔥 Сезон 16 Diablo IV\nСтарт 1 декабря в 20:30 по Москве.",
            'en' => "🔥 Diablo IV Season 16\nStarts on December 1 at 20:30 Moscow time.",
        ], '2026-12-01', '20:30');
        $before = $this->cardRow($serverId);
        $url = self::steamUrl(2344520, 3001);
        $this->feeds[self::DIABLO4] = self::rss(2344520, [
            [3001, 'Diablo IV Season 16 — What You Need to Know', self::text('Season 16 is live starting December 1, 2026 at 9:30 a.m. PT across all platforms.'), '2026-12-02T10:00:00+00:00'],
            [3002, 'Diablo IV Patch 2.5.1', self::text('Fixes.'), '2026-12-03T10:00:00+00:00'],
        ]);
        $this->answers[$url] = [self::league(['event' => 'launch', 'name' => 'Season 16', 'start' => self::startAt('2026-12-01', '09:30', 'America/Los_Angeles', 'starting December 1, 2026 at 9:30 a.m. PT'), 'card_description' => null])];

        $run = $this->collect(['leagues']);

        self::assertSame(['card_unchanged', 'Без изменений: в карточке те же дата и время', false, 1, null], [
            $this->at($run, 'sections', 0, 'items', 0, 'reason'), $this->at($run, 'sections', 0, 'items', 0, 'reason_text'),
            $this->at($run, 'sections', 0, 'items', 0, 'will_retry'), $this->at($run, 'sections', 0, 'items', 0, 'attempts'), $this->at($run, 'sections', 0, 'items', 0, 'changes'),
        ]);
        self::assertSame([2, 1], [$this->at($run, 'sections', 0, 'received'), \count($this->items($run))], 'A record without signs of a league is not considered.');
        self::assertSame(['card_not_found', 'card_not_found'], array_column($this->warnings($run), 'code'), 'PoE 2 and Last Epoch have no card here.');
        self::assertSame('Path of Exile 2: нет карточки лиги (группа вида «Карточки» с одной карточкой)', $this->warnings($run)[0]['text']);
        self::assertSame($before['updated_at'], $this->cardRow($serverId)['updated_at'], 'Nothing is written.');
        self::assertStringStartsWith("task: league\ngame: diablo-4 (Diablo IV)\nsource_url: ".$url."\npublished_at: 2026-12-02T10:00:00+00:00\ntruncated: no\n<league_card>\nopening_date: 2026-12-01\nopening_time_moscow: 20:30\n", $this->prompts[0]->user);
        self::assertStringEndsWith('</source_record>', $this->prompts[0]->user);
        self::assertStringContainsString('"league": the league block', $this->prompts[0]->system);
    }

    public function testAValueEnteredByHandIsNotOverwrittenAndACardChangesOnceIn24Hours(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $announce = self::steamUrl(2694490, 2101);
        $moved = self::steamUrl(2694490, 2102);
        $corrected = self::steamUrl(2694490, 2103);

        $this->feeds[self::POE2] = self::rss(2694490, [[2101, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00']]);
        $this->answers[$announce] = [self::league(self::newLeague())];
        $first = $this->collect(['leagues']);
        self::assertSame(['changed', [['code' => 'no_news_for_league', 'text' => 'Новости об этой лиге нет', 'detail' => null]]], [
            $this->at($first, 'sections', 0, 'items', 0, 'outcome'), $this->at($first, 'sections', 0, 'items', 0, 'warnings'),
        ], 'The card changes also without a news about the league.');

        $this->clock->modify('2026-12-15 10:00:00+00:00');
        $this->feeds[self::POE2] = self::rss(2694490, [[2102, 'Path of Exile 2: 0.5 League Launch Date Change', self::text('Rise of the Abyssal now launches January 16, 2027 at 11:00 a.m. PST instead.'), '2026-12-15T09:30:00+00:00']]);
        $this->answers[$moved] = [self::league(['event' => 'date_change', 'name' => 'Rise of the Abyssal', 'start' => self::startAt('2027-01-16', '11:00', 'America/Los_Angeles', 'launches January 16, 2027 at 11:00 a.m. PST'), 'card_description' => null])];
        $second = $this->collect(['leagues']);
        self::assertSame(['card_changed_recently', true, [['field' => 'opening_time', 'label' => 'Время открытия (МСК)', 'before' => '00:00', 'after' => '22:00']]], [
            $this->at($second, 'sections', 0, 'items', 0, 'reason'), $this->at($second, 'sections', 0, 'items', 0, 'will_retry'), $this->at($second, 'sections', 0, 'items', 0, 'changes'),
        ]);
        self::assertSame([[
            'code' => 'card_changed_recently',
            'text' => 'Карточка «Path of Exile 2» уже менялась за последние 24 часа, а источник снова сообщает другие дату или время',
            'detail' => null,
        ]], \array_slice($this->warnings($second), 2), 'After the warnings about Diablo IV and Last Epoch without a card.');
        self::assertSame('00:00:00', $this->cardRow($serverId)['opening_time']);

        $this->clock->modify('2026-12-16 09:30:00+00:00');
        $third = $this->collect(['leagues']);
        self::assertSame(['changed', 1], [$this->at($third, 'sections', 0, 'items', 0, 'outcome'), $this->at($third, 'sections', 0, 'items', 0, 'attempts')]);
        self::assertSame(['2027-01-16', '22:00:00'], [$this->cardRow($serverId)['opening_date'], $this->cardRow($serverId)['opening_time']], 'A move of the same league written by the section: date and time change.');
        self::assertCount(2, $this->prompts, 'The answer kept from the second run is used without a new request.');

        $this->sql("UPDATE servers SET opening_time = '23:00:00' WHERE id = ?", $serverId);
        $this->clock->modify('2026-12-18 09:30:00+00:00');
        $this->feeds[self::POE2] = self::rss(2694490, [[2103, 'Path of Exile 2: 0.5 League Launch Time Update', self::text('Rise of the Abyssal launches January 16, 2027 at 10:00 a.m. PST, an hour earlier.'), '2026-12-18T08:00:00+00:00']]);
        $this->answers[$corrected] = [self::league(['event' => 'date_change', 'name' => 'Rise of the Abyssal', 'start' => self::startAt('2027-01-16', '10:00', 'America/Los_Angeles', 'launches January 16, 2027 at 10:00 a.m. PST'), 'card_description' => null])];
        $fourth = $this->collect(['leagues']);
        self::assertSame([
            'manual_value_differs', 'В карточке значение, введённое вручную, источник указывает другое — проверьте. Карточка не изменена', false,
            [['field' => 'opening_time', 'label' => 'Время открытия (МСК)', 'before' => '23:00', 'after' => '21:00']],
        ], [
            $this->at($fourth, 'sections', 0, 'items', 0, 'reason'), $this->at($fourth, 'sections', 0, 'items', 0, 'reason_text'),
            $this->at($fourth, 'sections', 0, 'items', 0, 'will_retry'), $this->at($fourth, 'sections', 0, 'items', 0, 'changes'),
        ]);
        self::assertSame('23:00:00', $this->cardRow($serverId)['opening_time'], 'The value entered by hand stays.');
    }

    public function testABlockThatFailsAChecksLeavesTheCardAndIsAskedOnceMore(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $before = $this->cardRow($serverId);
        $cases = [
            2201 => ['launches January 15, 2027 at 1:00 p.m. PST', self::newLeague(['start' => self::startAt('2027-01-15', '13:00', 'America/Los_Angeles', 'launches January 15, 2027 at 2:00 p.m. PST')]), 'quote_not_found'],
            2202 => ['launches January 15, 2027 at 1:00 p.m. on all platforms', self::newLeague(['start' => self::startAt('2027-01-15', '13:00', 'America/Los_Angeles', 'launches January 15, 2027 at 1:00 p.m.')]), 'timezone_mismatch'],
            2203 => ['launches December 10, 2026 at 10:00 a.m. PST', self::newLeague(['start' => self::startAt('2026-12-10', '10:00', 'America/Los_Angeles', 'launches December 10, 2026 at 10:00 a.m. PST')]), 'earlier_league'],
            2204 => ['launches July 1, 2027 at 10:00 a.m. PDT', self::newLeague(['start' => self::startAt('2027-07-01', '10:00', 'America/Los_Angeles', 'launches July 1, 2027 at 10:00 a.m. PDT')]), 'start_range'],
            2205 => ['launches January 15, 2027 at 1:00 p.m. PST', self::newLeague(['card_description' => ['ru' => self::ruDescription().' Розыгрыш: https://evil.test', 'en' => self::enDescription()]]), 'description'],
        ];
        $records = [];

        foreach ($cases as $number => [$fact, $block]) {
            $records[] = [$number, 'Path of Exile 2: 0.5 League News '.$number, self::text('The next league Rise of the Abyssal '.$fact.'.'), \sprintf('2026-12-13T%02d:00:00+00:00', $number - 2200)];
            $this->answers[self::steamUrl(2694490, $number)] = [self::league($block), self::league($block)];
        }

        $this->feeds[self::POE2] = self::rss(2694490, $records);

        $run = $this->collect(['leagues']);

        self::assertSame(array_column($cases, 2), array_column($this->items($run), 'check'));
        self::assertSame(array_fill(0, 5, 'ai_invalid_answer'), array_column($this->items($run), 'reason'));
        self::assertSame('Ответ ИИ не прошёл проверку: новая лига раньше текущей в карточке', $this->at($run, 'sections', 0, 'items', 2, 'reason_text'));
        self::assertSame([array_fill(0, 5, true), array_fill(0, 5, 1)], [array_column($this->items($run), 'will_retry'), array_column($this->items($run), 'attempts')]);
        self::assertContains(['code' => 'ai_invalid_answers', 'text' => 'Ответы ИИ не прошли проверку 5 раз за запуск', 'detail' => null], $this->warnings($run));
        self::assertSame($before['updated_at'], $this->cardRow($serverId)['updated_at']);

        $second = $this->collect(['leagues']);
        self::assertSame([array_fill(0, 5, false), array_fill(0, 5, 2)], [array_column($this->items($second), 'will_retry'), array_column($this->items($second), 'attempts')], 'The second failed attempt is the last.');

        $third = $this->collect(['leagues']);
        self::assertSame([5, [], 10], [$this->at($third, 'sections', 0, 'known'), $this->at($third, 'sections', 0, 'items'), \count($this->prompts)]);
        self::assertSame($before['updated_at'], $this->cardRow($serverId)['updated_at']);
    }

    public function testAnErrorOfTheServiceInTheNewsFailsTheLeaguesAndCardsSwitchedOffAreNotTouched(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $diablo = $this->createCard('diablo-4', 'diablo_4_season', ['ru' => '🔥 Сезон 16', 'en' => '🔥 Season 16'], '2026-12-01', '20:30');
        $this->sql('UPDATE servers SET is_active = false WHERE id = ?', $diablo);
        $url = self::steamUrl(2694490, 2301);
        $this->feeds[self::POE2] = self::rss(2694490, [[2301, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00']]);
        $this->answers[$url] = [new AiExchange(AiCallResult::AuthFailed, null, 401, detail: 'AI service answered HTTP 401 (authentication_error): invalid x-api-key')];

        $run = $this->collect(['news', 'leagues']);

        self::assertCount(1, $this->prompts);
        self::assertSame(['failed', 'ai_auth_failed', 'ИИ-сервис не принял ключ'], [$this->at($run, 'sections', 1, 'status'), $this->at($run, 'sections', 1, 'reason'), $this->at($run, 'sections', 1, 'reason_text')]);
        self::assertSame(['AI service answered HTTP 401 (authentication_error): invalid x-api-key', 'AI service answered HTTP 401 (authentication_error): invalid x-api-key'], [
            $this->at($run, 'sections', 0, 'detail'), $this->at($run, 'sections', 1, 'detail'),
        ], 'The same explanation as the section "news" that met the error.');
        self::assertSame(['ai_not_called', true, 0], [$this->at($run, 'sections', 1, 'items', 0, 'reason'), $this->at($run, 'sections', 1, 'items', 0, 'will_retry'), $this->at($run, 'sections', 1, 'items', 0, 'attempts')]);
        self::assertSame([
            ['code' => 'card_inactive', 'text' => 'Diablo IV: карточка или её группа выключены администратором, карточка не меняется', 'detail' => null],
            ['code' => 'card_not_found', 'text' => 'Last Epoch: нет карточки лиги (группа вида «Карточки» с одной карточкой)', 'detail' => null],
        ], $this->warnings($run, 1));
        self::assertSame(['2026-12-12', '22:00:00'], [$this->cardRow($serverId)['opening_date'], $this->cardRow($serverId)['opening_time']]);
    }

    /**
     * @return iterable<string, array{list<array{int, string, string}>, string, string}>
     */
    public static function serviceFailures(): iterable
    {
        yield 'rejected key' => [[[401, 'authentication_error', 'invalid x-api-key '.self::KEY]], 'ai_auth_failed', 'AI service answered HTTP 401 (authentication_error): invalid x-api-key ***'];
        yield 'no money' => [[[402, 'billing_error', 'no credit left for '.self::KEY]], 'ai_billing', 'AI service answered HTTP 402 (billing_error): no credit left for ***'];
        yield 'unknown model' => [[[404, 'not_found_error', 'model: claude-haiku-5-5']], 'ai_model_unavailable', 'AI service answered HTTP 404 (not_found_error): model: claude-haiku-5-5'];
        yield 'overloaded twice' => [[[529, 'overloaded_error', 'Overloaded'], [529, 'overloaded_error', 'Overloaded, key '.self::KEY]], 'ai_unavailable', 'AI service answered HTTP 529 (overloaded_error): Overloaded, key ***'];
    }

    /**
     * The service is answered by the real client over a replaced HTTP client: the explanation is cleaned of the key as in
     * production. The section "leagues", stopped by the error the section "news" met, shows the same explanation (contract, 2.2).
     *
     * @param list<array{int, string, string}> $errors status, type and message of the answers of the service, in order
     */
    #[DataProvider('serviceFailures')]
    public function testLeaguesStoppedByAnErrorInTheNewsShowTheSameExplanationWithoutTheKey(array $errors, string $reason, string $detail): void
    {
        $this->start();
        $this->poe2Card();
        $this->feeds[self::POE2] = self::rss(2694490, [[2601, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00']]);
        $answers = array_map(static fn (array $error): MockResponse => new MockResponse(
            json_encode(['type' => 'error', 'error' => ['type' => $error[1], 'message' => $error[2]]], \JSON_THROW_ON_ERROR),
            ['http_code' => $error[0]],
        ), $errors);
        $http = new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? throw new \LogicException('No answer of the service is prepared.');
        });
        static::getContainer()->set(AiTextClient::class, new AnthropicMessagesClient($http));

        $run = $this->collect(['news', 'leagues']);
        $this->request('GET', '/api/v1/admin/content-collection/runs/'.$this->intAt($run, 'id'), token: $this->administratorToken());
        $details = (string) $this->client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertSame(\count($errors), $http->getRequestsCount(), 'The section "leagues" sends nothing.');
        self::assertSame([['news', 'failed', $reason, $detail], ['leagues', 'failed', $reason, $detail]], array_map(
            fn (int $section): array => [
                $this->at($this->data(), 'sections', $section, 'code'), $this->at($this->data(), 'sections', $section, 'status'),
                $this->at($this->data(), 'sections', $section, 'reason'), $this->at($this->data(), 'sections', $section, 'detail'),
            ],
            [0, 1],
        ));
        self::assertSame('ai_not_called', $this->at($this->data(), 'sections', 1, 'items', 0, 'reason'));
        self::assertStringNotContainsString(self::KEY, $details);
        self::assertStringNotContainsString(self::KEY, json_encode($run, \JSON_THROW_ON_ERROR));
    }

    public function testAnExpiredPlacementIsAWarningOfTheChange(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $this->sql("UPDATE placements SET expires_at = '2026-12-14 00:00:00' WHERE server_id = ?", $serverId);
        $url = self::steamUrl(2694490, 2401);
        $this->feeds[self::POE2] = self::rss(2694490, [[2401, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00']]);
        $this->answers[$url] = [self::league(self::newLeague())];

        $run = $this->collect(['leagues']);

        self::assertSame(['changed', ['no_news_for_league', 'card_not_visible']], [$this->at($run, 'sections', 0, 'items', 0, 'outcome'), array_column($this->itemWarnings($run), 'code')]);
        self::assertSame('Размещение карточки истекло: карточка не видна на сайте', $this->itemWarnings($run)[1]['text']);
        self::assertSame('2027-01-16', $this->cardRow($serverId)['opening_date']);
    }

    public function testADryRunAsksNothingAndChangesNothing(): void
    {
        $this->start();
        $serverId = $this->poe2Card();
        $this->feeds[self::POE2] = self::rss(2694490, [
            [2501, 'Path of Exile 2: 0.5 Rise of the Abyssal League Announcement', self::text('The next league Rise of the Abyssal launches January 15, 2027 at 1:00 p.m. PST on PC and consoles.'), '2026-12-14T18:00:00+00:00'],
            [2502, 'Path of Exile 2 League Twitch Drops', self::text('Watch the league streams.'), '2026-12-14T19:00:00+00:00'],
        ]);
        $this->answers[self::steamUrl(2694490, 2501)] = [new AiExchange(AiCallResult::Answered, NewsAnswerCheckTest::answer(['league' => self::newLeague()]), 200)];
        $this->collect(['news']);
        $before = $this->cardRow($serverId);

        $run = $this->collect(['leagues'], dryRun: true);

        self::assertCount(1, $this->prompts, 'Only the request of the section "news" before.');
        self::assertSame([['changed', 'Была бы изменена', null], ['skipped', 'Пропущена', 'would_ask_ai']], array_map(
            static fn (array $item): array => [$item['outcome'], $item['outcome_text'], $item['reason']],
            $this->items($run),
        ), 'The block of the news is checked against the card without the service; a record the news filtered out would be asked about.');
        self::assertSame($before, $this->cardRow($serverId));
        self::assertSame([0, 0], [
            $this->connection()->fetchOne("SELECT COUNT(*) FROM content_collection_processed_records WHERE section = 'leagues'"),
            $this->connection()->fetchOne('SELECT COUNT(*) FROM content_collection_league_card_writes'),
        ]);
    }

    public function testWithoutCardsTheSectionReadsNothing(): void
    {
        $this->start();

        $run = $this->collect(['leagues']);

        self::assertSame(['skipped', 'no_cards', 'Нет ни одной карточки лиги, которую можно менять, подробности в предупреждениях', null, []], [
            $this->at($run, 'sections', 0, 'status'), $this->at($run, 'sections', 0, 'reason'), $this->at($run, 'sections', 0, 'reason_text'),
            $this->at($run, 'sections', 0, 'received'), $this->feedRequests,
        ]);
        self::assertSame(['card_not_found', 'card_not_found', 'card_not_found'], array_column($this->warnings($run), 'code'));
    }

    private function start(): void
    {
        $_ENV['CONTENT_AI_API_KEY'] = self::KEY;
        $_SERVER['CONTENT_AI_API_KEY'] = self::KEY;
        putenv('CONTENT_AI_API_KEY='.self::KEY);

        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->switchOn('all', 'news', 'leagues');
    }

    private function poe2Card(): int
    {
        return $this->createCard('poe2', 'poe2_new_league', ['ru' => self::POE2_RU, 'en' => self::POE2_EN], '2026-12-12', '22:00');
    }

    /**
     * A change of the card as the administrator makes it; the objects loaded before are forgotten, as in a new process.
     */
    private function sql(string $statement, int $serverId): void
    {
        $this->connection()->executeStatement($statement, [$serverId]);
        static::getContainer()->get(EntityManagerInterface::class)->clear();
    }

    /**
     * A game with its card group shown as cards and one placed server.
     *
     * @param array{ru: string, en: string} $description
     *
     * @return int id of the card
     */
    private function createCard(string $slug, string $group, array $description, string $date, string $time): int
    {
        $gameId = $this->createGame($slug);
        $this->admin('POST', '/api/v1/admin/server-groups', ['game_id' => $gameId, 'code' => $group, 'title' => ['ru' => 'Лига'], 'display_mode' => 'cards']);
        self::assertResponseStatusCodeSame(201);
        $groupId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/servers', [
            'game_id' => $gameId, 'name' => 'Card '.$slug, 'url' => 'https://example.com/'.$slug,
            'description' => $description, 'opening_date' => $date, 'opening_time' => $time,
        ]);
        self::assertResponseStatusCodeSame(201);
        $serverId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId, ['starts_at' => '2026-12-01T00:00:00+00:00', 'expires_at' => '2027-12-01T00:00:00+00:00']));
        self::assertResponseStatusCodeSame(201);

        return $serverId;
    }

    /**
     * @return array<string, mixed>
     */
    private function cardRow(int $serverId): array
    {
        $row = $this->connection()->fetchAssociative('SELECT name, url, description, opening_date, opening_time, is_vip, is_active, logo_id, likes_count, game_id, updated_at FROM servers WHERE id = ?', [$serverId]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @param list<string> $sections
     *
     * @return array<mixed> the run as in the admin API
     */
    private function collect(array $sections, bool $dryRun = false): array
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:content:collect'));
        $container = static::getContainer();

        foreach ([FeedFetcher::class, AiTextClient::class] as $service) {
            if (!$container->initialized($service)) {
                $container->set($service, $this);
            }
        }

        $tester->execute(['--format' => 'json', '--section' => $sections, '--dry-run' => $dryRun]);
        $run = json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($run, $tester->getDisplay());

        return $run;
    }

    /**
     * @param array<mixed> $run
     *
     * @return list<array<mixed>> items of the last section of the run
     */
    private function items(array $run): array
    {
        $sections = $run['sections'] ?? null;
        self::assertIsArray($sections);
        $items = $this->at($run, 'sections', \count($sections) - 1, 'items');
        self::assertIsList($items);
        $list = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $list[] = $item;
        }

        return $list;
    }

    /**
     * @param array<mixed> $run
     *
     * @return list<array<mixed>> warnings of a section
     */
    private function warnings(array $run, int $section = 0): array
    {
        $warnings = $this->at($run, 'sections', $section, 'warnings');
        self::assertIsList($warnings);
        $list = [];

        foreach ($warnings as $warning) {
            self::assertIsArray($warning);
            $list[] = $warning;
        }

        return $list;
    }

    /**
     * @param array<mixed> $run
     *
     * @return list<array<mixed>> warnings of the first item of the section "leagues"
     */
    private function itemWarnings(array $run): array
    {
        $warnings = $this->items($run)[0]['warnings'] ?? null;
        self::assertIsList($warnings);
        $list = [];

        foreach ($warnings as $warning) {
            self::assertIsArray($warning);
            $list[] = $warning;
        }

        return $list;
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function league(array $block, ?string $note = null): AiExchange
    {
        return new AiExchange(AiCallResult::Answered, (string) json_encode(['league' => $block, 'note' => $note], \JSON_UNESCAPED_UNICODE), 200, 3000, 400);
    }

    /**
     * The announcement of the next league of PoE 2, its start at 13:00 PST on January 15, 2027.
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private static function newLeague(array $override = []): array
    {
        return array_replace([
            'event' => 'announce',
            'name' => 'Rise of the Abyssal',
            'start' => self::startAt('2027-01-15', '13:00', 'America/Los_Angeles', 'launches January 15, 2027 at 1:00 p.m. PST'),
            'card_description' => ['ru' => self::ruDescription(), 'en' => self::enDescription()],
        ], $override);
    }

    /**
     * @return array{date: string, time: string, timezone: string, quote: string}
     */
    private static function startAt(string $date, string $time, string $timezone, string $quote): array
    {
        return ['date' => $date, 'time' => $time, 'timezone' => $timezone, 'quote' => $quote];
    }

    private static function ruDescription(): string
    {
        return "🔥 Лига Rise of the Abyssal\n"
            ."Следующая лига Path of Exile 2 открывается 16 января в 00:00 по Москве. В ней появятся бездонные провалы, новые уникальные предметы и переработанные умения монаха.\n\n"
            ."Соберите отряд и начните новую лигу с первого часа.\n"
            .'Билды: https://exilesbase.com/poe2';
    }

    private static function enDescription(): string
    {
        return "🔥 Rise of the Abyssal\n"
            ."The next Path of Exile 2 league opens on January 16 at 00:00 Moscow time. It brings abyssal rifts, new unique items and reworked Monk skills.\n\n"
            ."Gather a party and start the new league in its first hour.\n"
            .'Builds: https://exilesbase.com/poe2';
    }

    private static function steamUrl(int $appId, int $number): string
    {
        return \sprintf('https://store.steampowered.com/news/app/%d/view/%d', $appId, $number);
    }

    /**
     * A source text long enough for the selection, in English and unlike the texts of the answers.
     */
    private static function text(string $point): string
    {
        return $point.' The developers shared the details of this change in the official announcement for the players of the game, together with the schedule.';
    }

    /**
     * @param list<array{int, string, string, string}> $items number, title, text, time
     */
    private static function rss(int $appId, array $items): string
    {
        $xml = '<rss><channel>';

        foreach ($items as [$number, $title, $text, $time]) {
            $xml .= \sprintf(
                '<item><title>%s</title><guid>%s</guid><pubDate>%s</pubDate><description>%s</description></item>',
                htmlspecialchars($title, \ENT_XML1),
                self::steamUrl($appId, $number),
                (new \DateTimeImmutable($time))->format(\DATE_RSS),
                htmlspecialchars('<p>'.$text.'</p>', \ENT_XML1),
            );
        }

        return $xml.'</channel></rss>';
    }
}
