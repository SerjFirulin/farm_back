<?php

declare(strict_types=1);

namespace App\Tests\Functional\News;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Psr\Log\LoggerInterface;

final class NewsTest extends CatalogAdminTestCase
{
    /** Peak memory growth of one public list request of 100 long news: about 10 MB measured, the limit has a margin. */
    private const int LIST_MEMORY_GROWTH_LIMIT = 24 * 1024 * 1024;

    public function testAdminCrud(): void
    {
        $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'draft']));
        self::assertResponseStatusCodeSame(201);
        $news = $this->data();
        self::assertSame(['ru' => 'Новость', 'en' => 'News'], $news['title']);
        self::assertSame('draft', $news['status']);
        self::assertNull($news['published_at']);
        $id = $this->intAt($news, 'id');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'likes_count' => 40]));
        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->data()['status']);
        self::assertNotNull($this->data()['published_at'], 'Publishing without a date publishes now.');
        self::assertSame(40, $this->data()['likes_count']);

        $this->admin('GET', '/api/v1/admin/news?status=published');
        self::assertSame([$id], array_column($this->data(), 'id'));

        $this->admin('DELETE', '/api/v1/admin/news/'.$id);
        self::assertResponseStatusCodeSame(204);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testValidation(): void
    {
        $this->admin('POST', '/api/v1/admin/news', ['title' => ['ru' => ' ', 'en' => 'News'], 'content' => ['ru' => ''], 'status' => 'archived', 'likes_count' => -1]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['title.ru', 'content.ru', 'status', 'likes_count'], $this->violationFields());

        $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'draft', 'title' => ['ru' => str_repeat('а', 256)]]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_news_title', $this->errorCode());
    }

    public function testManualSeoIsOptionalPerFieldAndLanguage(): void
    {
        $empty = ['meta_title' => null, 'meta_description' => null, 'meta_keywords' => null];
        $id = $this->news(['status' => 'published']);
        self::assertSame($empty, $this->seoFields($this->data()));

        $manual = [
            'meta_title' => ['ru' => '', 'en' => ' English only '],
            'meta_description' => ['ru' => "\u{A0}<b>Описание</b> \"x\"\u{A0}", 'en' => null],
            'meta_keywords' => ['ru' => 'один, два', 'en' => 'one, two'],
        ];
        $saved = [
            'meta_title' => ['en' => 'English only'],
            'meta_description' => ['ru' => '<b>Описание</b> "x"'],
            'meta_keywords' => ['ru' => 'один, два', 'en' => 'one, two'],
        ];
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', ...$manual]));
        self::assertResponseIsSuccessful();
        self::assertSame($saved, $this->seoFields($this->data()));

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($saved, $this->seoFields($this->data()));
        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame($saved, $this->seoFields($this->first()));

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', ...$saved]));
        self::assertSame($saved, $this->seoFields($this->data()), 'The response can be sent back unchanged.');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body([
            'status' => 'published',
            'meta_title' => ['ru' => '', 'en' => " \u{A0}"],
            'meta_description' => ['ru' => null, 'en' => null],
            'meta_keywords' => new \stdClass(),
        ]));
        self::assertResponseIsSuccessful();
        self::assertSame($empty, $this->seoFields($this->data()));

        self::assertSame($saved, $this->seoFields($this->createWith($manual)), 'SEO can be set on creation.');
        $created = $this->intAt($this->data(), 'id');
        $this->admin('PUT', '/api/v1/admin/news/'.$created, $this->body(['status' => 'draft']));
        self::assertSame($empty, $this->seoFields($this->data()), 'PUT replaces the news: omitted fields are cleared.');
    }

    public function testManualSeoLimits(): void
    {
        $atLimit = [
            'meta_title' => ['ru' => ' '.str_repeat('я', 255).' ', 'en' => str_repeat('a', 255)],
            'meta_description' => ['ru' => str_repeat('я', 500)],
            'meta_keywords' => ['en' => str_repeat('a', 500)],
        ];
        $id = $this->intAt($this->createWith($atLimit), 'id');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body([
            'status' => 'draft',
            'meta_title' => ['ru' => str_repeat('я', 256), 'en' => str_repeat('a', 256)],
            'meta_description' => ['ru' => str_repeat('я', 501), 'en' => str_repeat('a', 501)],
            'meta_keywords' => ['ru' => str_repeat('я', 501), 'en' => str_repeat('a', 501)],
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->errorCode());
        self::assertSame(
            ['meta_title.ru', 'meta_title.en', 'meta_description.ru', 'meta_description.en', 'meta_keywords.ru', 'meta_keywords.en'],
            $this->violationFields(),
        );

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'meta_title' => 'text', 'meta_keywords' => ['en' => 5]]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['meta_title', 'meta_keywords.en'], $this->violationFields());

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame(['ru' => str_repeat('я', 255), 'en' => str_repeat('a', 255)], $this->data()['meta_title'], 'Rejected changes are not saved.');
    }

    public function testNullCharacterIsRejectedInEveryText(): void
    {
        $fields = ['title', 'content', 'short_description', 'meta_title', 'meta_description', 'meta_keywords'];
        $id = $this->news(['status' => 'draft', 'meta_title' => ['ru' => 'Ручной']]);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        $before = $this->data();

        foreach ($fields as $field) {
            foreach (['ru', 'en'] as $language) {
                $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body([
                    'status' => 'published',
                    $field => ['ru' => 'Другой', $language => "a\0b"],
                ]));
                self::assertResponseStatusCodeSame(422);
                self::assertSame('validation_failed', $this->errorCode());
                self::assertSame([$field.'.'.$language], $this->violationFields());
            }
        }

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($before, $this->data(), 'Rejected changes are not saved.');
    }

    public function testMultilineTextsAreAccepted(): void
    {
        $text = ['ru' => "Первая строка\r\n\r\n\tВторая\nстрока", 'en' => "First line\nSecond line"];
        $texts = array_fill_keys(['title', 'content', 'short_description', 'meta_title', 'meta_description', 'meta_keywords'], $text);
        $id = $this->news(['status' => 'draft']);

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', ...$texts]));
        self::assertResponseIsSuccessful();

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        foreach ($texts as $field => $expected) {
            self::assertSame($expected, $this->data()[$field]);
        }
    }

    public function testManualSeoIsChangedOnlyByAdministration(): void
    {
        $id = $this->news(['status' => 'published']);
        $body = $this->body(['status' => 'published', 'meta_title' => ['ru' => 'Ручной']]);

        foreach ([null, $this->userToken('player@example.com')] as $token) {
            $this->request('PUT', '/api/v1/admin/news/'.$id, $body, $token);
            self::assertResponseStatusCodeSame(401);
            $this->request('POST', '/api/v1/admin/news', $body, $token);
            self::assertResponseStatusCodeSame(401);
        }

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertNull($this->data()['meta_title']);

        foreach ([$this->adminToken, $this->administratorToken()] as $token) {
            $this->request('PUT', '/api/v1/admin/news/'.$id, $body, $token);
            self::assertResponseIsSuccessful();
            self::assertSame(['ru' => 'Ручной'], $this->data()['meta_title']);
        }
    }

    public function testPublicListShowsPublishedNewsInRequestLanguage(): void
    {
        $this->news(['status' => 'published', 'published_at' => (new \DateTimeImmutable('-2 days'))->format(\DATE_ATOM), 'title' => ['ru' => 'Старая']]);
        $this->news(['status' => 'published', 'published_at' => (new \DateTimeImmutable('-1 hour'))->format(\DATE_ATOM)]);
        $this->news(['status' => 'draft']);
        $this->news(['status' => 'published', 'published_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM), 'title' => ['ru' => 'Запланированная']]);

        $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => 'en']);

        self::assertResponseIsSuccessful();
        $items = $this->data();
        self::assertSame(['News', 'Старая'], array_column($items, 'title'));
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 2], $this->json()['meta'] ?? null);
        self::assertIsArray($items[0]);
        self::assertSame('Short', $items[0]['short_description']);
        self::assertArrayNotHasKey('content', $items[0]);
        self::assertFalse($items[0]['liked']);
    }

    public function testUserLikesPublishedNewsOnceAndSeesLikedFlag(): void
    {
        $published = $this->news(['status' => 'published', 'likes_count' => 10]);
        $other = $this->news(['status' => 'published']);
        $draft = $this->news(['status' => 'draft']);
        $token = $this->userToken('player@example.com');

        $this->request('POST', '/api/v1/news/'.$published.'/like', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['likes_count' => 11, 'liked' => true], $this->data());

        $this->request('POST', '/api/v1/news/'.$published.'/like', token: $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('already_liked', $this->errorCode());

        $this->request('POST', '/api/v1/news/'.$draft.'/like', token: $token);
        self::assertResponseStatusCodeSame(404);

        $this->request('POST', '/api/v1/news/'.$published.'/like');
        self::assertResponseStatusCodeSame(401);

        $this->request('GET', '/api/v1/news', token: $token);
        $liked = array_column($this->data(), 'liked', 'id');
        self::assertSame([$other => false, $published => true], $liked);
        self::assertSame([0, 11], array_column($this->data(), 'likes_count'));

        $this->request('GET', '/api/v1/news');
        self::assertSame([false, false], array_column($this->data(), 'liked'), 'Guests share the cached page without likes.');
    }

    public function testPublicNewsItem(): void
    {
        $id = $this->news(['status' => 'published', 'likes_count' => 10]);
        $draft = $this->news(['status' => 'draft']);
        $scheduled = $this->news(['status' => 'published', 'published_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM)]);

        $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => 'en']);
        $listed = $this->first();
        $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('content', $listed);
        self::assertEqualsCanonicalizing($listed + ['content' => 'Text', 'source_url' => null], $this->data(), 'Same fields as in the list, plus the text and the source.');
        self::assertSame('News', $this->data()['title']);

        foreach ([$draft, $scheduled, 999999, '99999999999999999999'] as $hidden) {
            $this->request('GET', '/api/v1/news/'.$hidden);
            self::assertResponseStatusCodeSame(404);
        }

        $token = $this->userToken('player@example.com');
        $this->request('GET', '/api/v1/news/'.$id, token: $token);
        self::assertFalse($this->data()['liked']);

        $this->request('POST', '/api/v1/news/'.$id.'/like', token: $token);
        $this->request('GET', '/api/v1/news/'.$id, token: $token);
        self::assertTrue($this->data()['liked']);
        self::assertSame(11, $this->data()['likes_count']);

        $this->request('GET', '/api/v1/news/'.$id);
        self::assertFalse($this->data()['liked'], 'Guests do not see the like of another user.');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft']));
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertResponseStatusCodeSame(404, 'Cache was reset.');
    }

    public function testPublicContentIsSanitizedAndStoredContentIsNot(): void
    {
        $content = [
            'ru' => '<h2>Осада</h2><p onclick="void 0">Итоги <strong>дня</strong></p><script>void 0</script><img src="/uploads/a.webp" onerror="void 0">',
            'en' => '<ul><li><a href="javascript:void 0">Siege</a></li></ul><iframe src="/admin"></iframe><svg onload="void 0"></svg>',
        ];
        $public = [
            'ru' => '<h2>Осада</h2><p>Итоги <strong>дня</strong></p><img src="/uploads/a.webp" />',
            'en' => '<ul><li><a>Siege</a></li></ul>',
        ];
        $id = $this->news(['status' => 'published', 'content' => $content]);
        self::assertSame($content, $this->data()['content']);

        foreach ($public as $locale => $expected) {
            foreach (['first request', 'cached'] as $attempt) {
                $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => $locale]);
                self::assertSame($expected, $this->data()['content'], $attempt);
                $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => $locale]);
                self::assertArrayNotHasKey('content', $this->first(), $attempt);
            }
        }

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($content, $this->data()['content']);
        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame($content, $this->first()['content']);
    }

    public function testPlainTextsAreNotChanged(): void
    {
        $text = "R&D: 1 < 2 > 0, \"x\" &amp;\n\nвторой абзац";
        $id = $this->news(['status' => 'published', 'content' => ['ru' => $text], 'short_description' => ['ru' => '<b>Кратко</b> & ясно'], 'title' => ['ru' => '<i>Осада</i> & замок']]);

        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame($text, $this->data()['content']);
        self::assertSame('<b>Кратко</b> & ясно', $this->data()['short_description'], 'The site shows it as plain text.');
        self::assertSame('<i>Осада</i> & замок', $this->data()['title'], 'The site shows it as plain text.');
    }

    public function testTooComplexHtmlIsRejectedInContent(): void
    {
        $id = $this->news(['status' => 'published']);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        $before = $this->data();

        foreach (['ru', 'en'] as $language) {
            $body = $this->body(['status' => 'published', 'content' => ['ru' => 'Текст', $language => self::tooComplexHtml()]]);

            foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
                $this->admin($method, $uri, $body);
                self::assertResponseStatusCodeSame(422);
                self::assertSame('validation_failed', $this->errorCode());
                self::assertSame(['content.'.$language], $this->violationFields());
            }
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'));
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($before, $this->data(), 'Rejected changes are not saved.');

        $word = str_repeat('<p class=MsoNormal><b><span lang=EN-US>Раздел.</span><span> Текст <i>курсив<o:p></o:p></span></p>', 300);
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'content' => ['ru' => $word, 'en' => $word]]));
        self::assertResponseIsSuccessful('Word text with unclosed b and i is accepted.');
        $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'ru']);
        self::assertStringStartsWith('<p><b><span lang="EN-US">Раздел.</span><span> Текст <i>курсив', $this->stringAt($this->data(), 'content'));
    }

    public function testStoredTooComplexHtmlIsShownAsText(): void
    {
        $other = $this->news(['status' => 'published', 'published_at' => (new \DateTimeImmutable('-1 day'))->format(\DATE_ATOM)]);
        $id = $this->news(['status' => 'published']);
        $content = ['ru' => self::tooComplexHtml(), 'en' => '<p>Text</p>'];
        $this->connection()->executeStatement('UPDATE news SET content = ? WHERE id = ?', [json_encode($content, \JSON_THROW_ON_ERROR), $id]);
        $text = '<div>'.implode(' ', array_fill(0, 1500, 'x')).'</div>';

        foreach (['first request', 'cached'] as $attempt) {
            $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => 'ru']);
            self::assertResponseIsSuccessful();
            self::assertSame([$id, $other], array_column($this->data(), 'id'), $attempt);
            self::assertSame([[$id, false], [$other, false]], array_map(static fn (mixed $item): array => \is_array($item) ? [$item['id'], isset($item['content'])] : [], $this->data()), $attempt);

            $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'ru']);
            self::assertResponseIsSuccessful();
            self::assertSame($text, $this->data()['content'], $attempt);

            $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'en']);
            self::assertSame('<p>Text</p>', $this->data()['content'], $attempt);
        }

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($content, $this->data()['content'], 'The stored text is not changed.');
    }

    /**
     * Runs in its own process: the check is about the peak memory of the whole process, which otherwise depends on
     * how many tests ran before it and sits close to the 128 MB limit.
     */
    #[RunInSeparateProcess]
    public function testPublicListDoesNotCarryTextsAndIsSmall(): void
    {
        $text = str_repeat('Я😀<&>"\'', 4000);
        $this->news(['status' => 'published', 'content' => ['ru' => $text, 'en' => $text]]);
        $connection = $this->connection();
        $columns = $connection->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'news' AND table_schema = current_schema() AND column_name <> 'id'");
        $list = implode(', ', array_map(static fn (mixed $column): string => \is_string($column) ? $column : '', $columns));
        $connection->executeStatement(\sprintf('INSERT INTO news (%s) SELECT %s FROM news CROSS JOIN generate_series(1, 99)', $list, $list));

        // Warm-up: the kernel and the services are booted before the measurement, so only the list request is measured.
        $this->request('GET', '/api/v1/news/1');

        foreach (['ru', 'en'] as $locale) {
            gc_collect_cycles();
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $this->request('GET', '/api/v1/news?per_page=100', headers: ['Accept-Language' => $locale]);
            $peakGrowth = memory_get_peak_usage() - $before;
            self::assertLessThan(self::LIST_MEMORY_GROWTH_LIMIT, $peakGrowth, 'The list request of 100 long news stays within its memory budget.');
            self::assertResponseStatusCodeSame(200);
            self::assertCount(100, $this->data());
            self::assertSame(['page' => 1, 'per_page' => 100, 'total' => 100], $this->json()['meta'] ?? null);
            self::assertLessThan(100000, \strlen((string) $this->client->getResponse()->getContent()), 'The list does not carry the texts.');

            foreach ($this->data() as $item) {
                self::assertIsArray($item);
                self::assertArrayNotHasKey('content', $item);
            }
        }

        $this->request('GET', '/api/v1/news/1');
        self::assertSame($text, $this->data()['content']);
    }

    public function testStaleCachedListOfOldFormatIsNotShown(): void
    {
        $this->news(['status' => 'published']);
        $cache = static::getContainer()->get('app.tagged_cache');
        foreach (['news.list.ru.1.20', 'news.list.v2.ru.1.20'] as $oldKey) {
            $cache->get($oldKey, static fn (): string => 'list from the previous version');
        }

        $this->request('GET', '/api/v1/news');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->data());
        self::assertArrayNotHasKey('content', $this->first());
    }

    public function testAdminChangesRefreshPublicList(): void
    {
        $id = $this->news(['status' => 'published']);
        $this->request('GET', '/api/v1/news');
        self::assertCount(1, $this->data());

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft']));
        $this->request('GET', '/api/v1/news');
        self::assertCount(0, $this->data());
    }

    public function testModifiedAtEqualsPublishedAtWhenContentWasNeverChanged(): void
    {
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);

        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at']);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['modified_at']);

        $this->request('GET', '/api/v1/news');
        self::assertSame(['2026-01-01T00:00:00+00:00'], array_column($this->data(), 'modified_at'));
    }

    public function testModifiedAtChangesWithTextsAndImage(): void
    {
        $image = $this->createMediaFile();
        $other = $this->createMediaFile();
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);

        $changes = [
            'title' => ['title' => ['ru' => 'Новость', 'en' => 'Changed']],
            'short description' => ['short_description' => ['ru' => 'Кратко']],
            'content in one language' => ['content' => ['ru' => 'Текст']],
            'added image' => ['image_id' => $image],
            'another image' => ['image_id' => $other],
        ];

        foreach ($changes as $name => $change) {
            $this->pinContentChange($id);
            $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', ...$change]));
            self::assertResponseIsSuccessful();

            $this->request('GET', '/api/v1/news/'.$id);
            self::assertGreaterThan(self::PINNED, $this->modifiedAt($id), 'Changed: '.$name);
            self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at']);
            $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']));
        }

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', 'image_id' => $image]));
        $this->pinContentChange($id);
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']));
        self::assertGreaterThan(self::PINNED, $this->modifiedAt($id), 'Changed: removed image.');
    }

    public function testModifiedAtDoesNotChangeWithoutVisibleChange(): void
    {
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', 'likes_count' => 1]);
        $this->pinContentChange($id);

        $unchanged = [
            'same texts' => [],
            'meta tags' => ['meta_title' => ['ru' => 'Мета', 'en' => 'Meta'], 'meta_description' => ['en' => 'Description'], 'meta_keywords' => ['ru' => 'слова']],
            'likes counter' => ['likes_count' => 7],
            'same texts with spaces around' => ['title' => ['ru' => ' Новость ', 'en' => 'News ']],
        ];

        foreach ($unchanged as $name => $change) {
            $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', ...$change]));
            self::assertResponseIsSuccessful();
            $this->request('GET', '/api/v1/news/'.$id);
            self::assertSame(self::PINNED, $this->data()['modified_at'], 'Not changed: '.$name);
        }

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => '2026-01-01T00:00:00+00:00']));
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']));
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame(self::PINNED, $this->data()['modified_at'], 'Not changed: status.');

        $token = $this->userToken('player@example.com');
        $this->request('POST', '/api/v1/news/'.$id.'/like', token: $token);
        self::assertResponseIsSuccessful();
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame(self::PINNED, $this->data()['modified_at'], 'Not changed: like.');
    }

    public function testModifiedAtIsOneForAllLanguagesAndNotEarlierThanPublication(): void
    {
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $this->pinContentChange($id);
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', 'title' => ['ru' => 'Новость', 'en' => 'Edited']]));

        $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'ru']);
        $russian = $this->data()['modified_at'];
        self::assertGreaterThan(self::PINNED, $russian);
        $this->request('GET', '/api/v1/news/'.$id, headers: ['Accept-Language' => 'en']);
        self::assertSame($russian, $this->data()['modified_at']);

        $this->connection()->executeStatement("UPDATE news SET published_at = '2026-01-01 00:00:00', content_changed_at = '2025-12-31 00:00:00' WHERE id = ?", [$id]);
        static::getContainer()->get('app.tagged_cache')->clear();
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['modified_at'], 'A change before the publication gives the publication date.');
    }

    public function testNewsChangeResetsCachedModifiedAt(): void
    {
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $this->request('GET', '/api/v1/news/'.$id);
        $this->request('GET', '/api/v1/news');
        self::assertSame(['2026-01-01T00:00:00+00:00'], array_column($this->data(), 'modified_at'));

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', 'content' => ['ru' => 'Новый текст']]));

        $this->request('GET', '/api/v1/news');
        $modified = array_column($this->data(), 'modified_at');
        self::assertCount(1, $modified);
        self::assertGreaterThan('2026-01-01T00:00:00+00:00', $modified[0]);
        self::assertGreaterThan('2026-01-01T00:00:00+00:00', $this->modifiedAt($id));
    }

    public function testAdminSetsChangesAndRemovesGameAndSource(): void
    {
        $game = $this->createGame('poe2');
        $other = $this->createGame('lineage-2');

        $id = $this->news(['status' => 'draft']);
        self::assertNull($this->data()['game_id']);
        self::assertNull($this->data()['game']);
        self::assertNull($this->data()['source_url']);
        self::assertArrayNotHasKey('import_key', $this->data());

        $with = ['game_id' => $game, 'source_url' => 'https://example.com/post'];
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', ...$with]));
        self::assertResponseIsSuccessful();
        self::assertSame($game, $this->data()['game_id']);
        self::assertSame(['id' => $game, 'slug' => 'poe2', 'name' => 'Lineage 2'], $this->data()['game']);
        self::assertSame('https://example.com/post', $this->data()['source_url']);

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame($game, $this->first()['game_id']);
        self::assertSame('https://example.com/post', $this->first()['source_url']);

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'game_id' => $other, 'source_url' => '']));
        self::assertSame($other, $this->data()['game_id']);
        self::assertNull($this->data()['source_url'], 'An empty string is no source.');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', ...$with]));
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'game_id' => null, 'source_url' => null]));
        self::assertNull($this->data()['game']);
        self::assertNull($this->data()['source_url']);

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', ...$with]));
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft']));
        self::assertNull($this->data()['game_id'], 'PUT replaces the news: omitted fields are cleared.');
        self::assertNull($this->data()['source_url'], 'PUT replaces the news: omitted fields are cleared.');

        $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'draft', ...$with]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame($game, $this->data()['game_id']);
    }

    public function testAdminGameAndSourceErrors(): void
    {
        $id = $this->news(['status' => 'draft']);

        foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
            $this->admin($method, $uri, $this->body(['status' => 'draft', 'game_id' => 9999]));
            self::assertResponseStatusCodeSame(404);
            self::assertSame('not_found', $this->errorCode());

            foreach ([0, -1, 'abc'] as $gameId) {
                $this->admin($method, $uri, $this->body(['status' => 'draft', 'game_id' => $gameId]));
                self::assertResponseStatusCodeSame(422);
                self::assertSame('validation_failed', $this->errorCode());
            }

            foreach (['javascript:alert(1)', 'ftp://example.com/a', 'not a url', '/relative', 'http://localhost/a', 'https://user:pass@example.com/a', 'https://user@example.com/a', 'https://example.com/'.str_repeat('a', 2048)] as $url) {
                $this->admin($method, $uri, $this->body(['status' => 'draft', 'source_url' => $url]));
                self::assertResponseStatusCodeSame(422, $url);
                self::assertSame(['source_url'], $this->violationFields());
            }
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertNull($this->data()['source_url']);
    }

    /**
     * T-142: PHP moves a date that does not exist to another one (2026-13-01 to 2027-01-01) instead of failing.
     */
    public function testAdminRejectsPublishedAtThatDoesNotExist(): void
    {
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $dates = ['2026-13-01T10:00:00+03:00', '2026-02-31T10:00:00+00:00', '2026-04-31T10:00:00+03:00', '2026-02-29T07:00:00.000Z', '2026-02-30T10:00:00'];

        foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
            foreach (['draft', 'published'] as $status) {
                foreach ($dates as $date) {
                    $this->admin($method, $uri, $this->body(['status' => $status, 'published_at' => $date]));
                    self::assertResponseStatusCodeSame(422, $method.' '.$date);
                    self::assertSame('validation_failed', $this->errorCode());
                    self::assertSame(['published_at'], $this->violationFields());
                }
            }
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at']);
        self::assertSame('published', $this->data()['status']);
    }

    /**
     * T-148: outside the tests the loose parse of a date that does not match Y-m-d\TH:i:sP (fractions of a second,
     * no offset) triggers a deprecation, and its log record creates a date of its own. That resets the parse warnings
     * of the request date, so a date that does not exist was accepted and moved. Here deprecations are logged the same
     * way, through the application logger. Since T-144 the loose parse is opted in explicitly and triggers none.
     */
    public function testAdminRejectsPublishedAtThatDoesNotExistWhenDeprecationsAreLogged(): void
    {
        $id = $this->news(['status' => 'draft', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $dates = ['2026-02-29T07:00:00.000Z', '2026-02-31T07:00:00.000Z', '2026-02-30T10:00:00', '2026-02-31T10:00:00'];
        $logger = self::getContainer()->get(LoggerInterface::class);
        $looseParse = 0;
        set_error_handler(static function (int $level, string $message) use ($logger, &$looseParse): bool {
            $logger->info($message);

            if (str_contains($message, 'using the loose constructor is deprecated')) {
                ++$looseParse;
            }

            return true;
        }, \E_USER_DEPRECATED);

        try {
            foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
                foreach ($dates as $date) {
                    $this->admin($method, $uri, $this->body(['status' => 'draft', 'published_at' => $date]));
                    self::assertResponseStatusCodeSame(422, $method.' '.$date);
                    self::assertSame('validation_failed', $this->errorCode());
                    self::assertSame(['published_at'], $this->violationFields());
                }
            }

            $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => '2028-02-29T07:00:00.000Z']));
            self::assertResponseIsSuccessful();
            self::assertSame('2028-02-29T07:00:00+00:00', $this->data()['published_at']);
        } finally {
            restore_error_handler();
        }

        self::assertSame(0, $looseParse, 'The loose parse is opted in explicitly and triggers no deprecation (T-144).');
        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
    }

    /**
     * T-142: the formats sent by the administration form and by the API itself are accepted as before.
     */
    public function testAdminAcceptsPublishedAtFormatsAsBefore(): void
    {
        $dates = [
            '2026-12-01T10:00:00+03:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T07:00:00.000Z' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T07:00:00+00:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00' => '2026-12-01T10:00:00+00:00',
            '2028-02-29T10:00:00+03:00' => '2028-02-29T07:00:00+00:00',
        ];
        $id = $this->news(['status' => 'draft']);

        foreach ($dates as $date => $stored) {
            foreach (['draft', 'published'] as $status) {
                $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => $status, 'published_at' => $date]));
                self::assertResponseStatusCodeSame(201, $date);
                self::assertSame($stored, $this->data()['published_at'], $date);

                $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => $status, 'published_at' => $date]));
                self::assertResponseIsSuccessful();
                self::assertSame($stored, $this->data()['published_at'], $date);
            }
        }

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => null]));
        self::assertResponseIsSuccessful();
        self::assertNull($this->data()['published_at']);
        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published']));
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->data()['published_at'], 'Publishing without a date publishes now.');
    }

    /**
     * T-144: symfony/serializer 8.1 deprecates the loose parse of a date outside Y-m-d\TH:i:sP and 9.0 rejects it.
     * published_at opts in to the loose parser explicitly: the same formats are accepted with the same result,
     * without a deprecation, and a date that does not exist is still rejected.
     */
    public function testAdminParsesPublishedAtFormatsWithoutDeprecation(): void
    {
        $dates = [
            '2026-12-01T07:00:00.000Z' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00' => '2026-12-01T10:00:00+00:00',
            '2026-12-01T07:00:00+00:00' => '2026-12-01T07:00:00+00:00',
        ];
        $id = $this->news(['status' => 'draft']);

        $deprecations = $this->looseDateParseDeprecations(function () use ($dates, $id): void {
            foreach ($dates as $date => $stored) {
                $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'published', 'published_at' => $date]));
                self::assertResponseStatusCodeSame(201, $date);
                self::assertSame($stored, $this->data()['published_at'], $date);

                $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => $date]));
                self::assertResponseIsSuccessful();
                self::assertSame($stored, $this->data()['published_at'], $date);
            }

            foreach (['2026-13-01', '2026-13-01T10:00:00+03:00', '2026-02-31T07:00:00.000Z', '2026-02-30T10:00:00'] as $date) {
                $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => $date]));
                self::assertResponseStatusCodeSame(422, $date);
                self::assertSame('validation_failed', $this->errorCode());
                self::assertSame(['published_at'], $this->violationFields());
            }
        });

        self::assertSame([], $deprecations);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame('2026-12-01T07:00:00+00:00', $this->data()['published_at'], 'Rejected dates change nothing.');
    }

    /**
     * T-145: PHP parses an offset with hours above 23 or minutes above 59 without a warning and shifts the date
     * (+03:60 becomes +04:00, +25:00 moves the date a day back), in every form of the offset it reads.
     */
    public function testAdminRejectsPublishedAtOffsetThatDoesNotExist(): void
    {
        $id = $this->news(['status' => 'draft', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $dates = [
            '2026-12-01T10:00:00+03:60',
            '2026-12-01T10:00:00+25:00',
            '2026-12-01T10:00:00+99:59',
            '2026-12-01T10:00:00-03:60',
            '2026-12-01T10:00:00-24:00',
            '2026-12-01T10:00:00.000+25:00',
            '2026-12-01T10:00:00+0360',
            '2026-12-01T10:00:00+25',
            '2026-12-01T10:00:00+3:60',
            '2026-12-01T10:00:00 +3:60',
            '2026-12-01T10:00:00 +25:00',
            '2026-12-01T10:00:00GMT+25:00',
            '2026-12-01T10:00:00GMT-03:60',
            '2026-12-01T10:00:00+25:00:00',
            '2026-12-01T10:00:00+03:60:00',
            '2026-12-01T10:00:00+360',
            '2026-12-01T10:00:00(+25:00)',
        ];

        foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
            foreach (['draft', 'published'] as $status) {
                foreach ($dates as $date) {
                    $this->admin($method, $uri, $this->body(['status' => $status, 'published_at' => $date]));
                    self::assertResponseStatusCodeSame(422, $method.' '.$date);
                    self::assertSame('validation_failed', $this->errorCode());
                    self::assertSame(['published_at'], $this->violationFields());
                }
            }
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at']);
        self::assertSame('draft', $this->data()['status']);
    }

    /**
     * T-145: offsets within 00-23 hours and 00-59 minutes keep the same date as before the check.
     */
    public function testAdminAcceptsPublishedAtOffsetsAsBefore(): void
    {
        $dates = [
            '2026-12-01T10:00:00+03:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00-12:00' => '2026-12-01T22:00:00+00:00',
            '2026-12-01T10:00:00+14:00' => '2026-11-30T20:00:00+00:00',
            '2026-12-01T10:00:00+23:59' => '2026-11-30T10:01:00+00:00',
            '2026-12-01T10:00:00-23:59' => '2026-12-02T09:59:00+00:00',
            '2026-12-01T10:00:00+0300' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00+3:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00 +03:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00GMT+3' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00-00:00' => '2026-12-01T10:00:00+00:00',
            '2026-12-01T10:00:00.000+03:00' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T07:00:00.000Z' => '2026-12-01T07:00:00+00:00',
            '2026-12-01T10:00:00' => '2026-12-01T10:00:00+00:00',
        ];
        $id = $this->news(['status' => 'draft']);

        foreach ($dates as $date => $stored) {
            $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'draft', 'published_at' => $date]));
            self::assertResponseStatusCodeSame(201, $date);
            self::assertSame($stored, $this->data()['published_at'], $date);

            $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => $date]));
            self::assertResponseIsSuccessful();
            self::assertSame($stored, $this->data()['published_at'], $date);
        }
    }

    /**
     * T-147: PHP adds the seconds of an offset to it without a warning (+03:00:60 becomes +03:01 and moves the date
     * a minute back). RFC 3339 allows only ±hh:mm, so an offset with seconds is rejected, zero seconds included.
     */
    public function testAdminRejectsPublishedAtOffsetWithSeconds(): void
    {
        $id = $this->news(['status' => 'draft', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $dates = [
            '2026-12-01T10:00:00+03:00:60',
            '2026-12-01T10:00:00+03:00:00',
            '2026-12-01T10:00:00-03:00:00',
            '2026-12-01T10:00:00+00:00:30',
            '2026-12-01T10:00:00+3:00:00',
            '2026-12-01T10:00:00+030000',
            '2026-12-01T10:00:00.000+03:00:60',
            '2026-12-01T10:00:00 +03:00:60',
            '2026-12-01T10:00:00GMT+03:00:60',
        ];

        foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
            foreach (['draft', 'published'] as $status) {
                foreach ($dates as $date) {
                    $this->admin($method, $uri, $this->body(['status' => $status, 'published_at' => $date]));
                    self::assertResponseStatusCodeSame(422, $method.' '.$date);
                    self::assertSame('validation_failed', $this->errorCode());
                    self::assertSame(['published_at'], $this->violationFields());
                }
            }
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at']);
        self::assertSame('draft', $this->data()['status']);
    }

    /**
     * T-151: a rejected published_at is reported as a date problem in the request language, not as a type of the value.
     */
    public function testRejectedPublishedAtMessageNamesTheDate(): void
    {
        $id = $this->news(['status' => 'draft', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $messages = [
            'ru' => 'Укажите существующую дату и время в формате ISO 8601.',
            'en' => 'Enter an existing date and time in ISO 8601 format.',
        ];
        $dates = [
            '2031-02-31T07:00:00+00:00', '2026-13-01T10:00:00+03:00', '2026-12-01T10:00:00+25:00', '2026-12-01T10:00:00+03:60',
            '2026-12-01T10:00:00+03:00:00', 'abc', '2026-13-01',
        ];

        foreach ([['POST', '/api/v1/admin/news'], ['PUT', '/api/v1/admin/news/'.$id]] as [$method, $uri]) {
            foreach ($messages as $language => $message) {
                foreach ($dates as $date) {
                    $this->request($method, $uri, $this->body(['status' => 'draft', 'published_at' => $date]), $this->adminToken, ['Accept-Language' => $language]);
                    self::assertResponseStatusCodeSame(422, $method.' '.$date);
                    self::assertSame('validation_failed', $this->errorCode());
                    self::assertSame([['published_at', $message]], $this->violationMessages(), $method.' '.$language.' '.$date);
                }
            }

            // An empty string or a value that is not a string keeps the type error of the value.
            foreach (['', ' ', 20261201] as $value) {
                $this->request($method, $uri, $this->body(['status' => 'draft', 'published_at' => $value]), $this->adminToken, ['Accept-Language' => 'ru']);
                self::assertResponseStatusCodeSame(422, $method.' '.var_export($value, true));
                self::assertSame('validation_failed', $this->errorCode());
                [[$typeField, $typeMessage]] = $this->violationMessages();
                self::assertSame('published_at', $typeField);
                self::assertStringStartsWith('Тип значения должен быть ', $typeMessage);
            }
        }

        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame('2026-01-01T00:00:00+00:00', $this->data()['published_at'], 'Rejected dates change nothing.');

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'draft', 'published_at' => null]));
        self::assertResponseIsSuccessful('published_at is optional: null removes the date as before.');
        self::assertNull($this->data()['published_at']);
    }

    public function testGameAndSourceRequireAdministrationAccess(): void
    {
        $game = $this->createGame('poe2');
        $body = $this->body(['status' => 'draft', 'game_id' => $game, 'source_url' => 'https://example.com']);

        foreach ([null, $this->userToken('player@example.com')] as $token) {
            $this->request('POST', '/api/v1/admin/news', $body, $token);
            self::assertResponseStatusCodeSame(401);
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertSame([], $this->data());
    }

    public function testPublicNewsShowsGameAndSource(): void
    {
        $logo = $this->createMediaFile();
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'poe2', 'name' => ['ru' => 'Путь изгнанника 2', 'en' => 'Path of Exile 2'], 'logo_id' => $logo]);
        $game = $this->intAt($this->data(), 'id');
        $logoUrl = $this->mediaUrl($logo);
        $withGame = $this->news(['status' => 'published', 'published_at' => '2026-01-02T00:00:00+00:00', 'game_id' => $game, 'source_url' => 'https://example.com/poe']);
        $without = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);

        foreach (['en' => 'Path of Exile 2', 'ru' => 'Путь изгнанника 2'] as $locale => $name) {
            $expected = ['id' => $game, 'slug' => 'poe2', 'name' => $name, 'logo_url' => $logoUrl];
            $this->request('GET', '/api/v1/news', headers: ['Accept-Language' => $locale]);
            self::assertSame([$withGame, $without], array_column($this->data(), 'id'));
            self::assertSame($expected, $this->first()['game']);
            self::assertArrayNotHasKey('source_url', $this->first());
            self::assertNull($this->secondItem()['game']);

            $this->request('GET', '/api/v1/news/'.$withGame, headers: ['Accept-Language' => $locale]);
            self::assertSame($expected, $this->data()['game']);
            self::assertSame('https://example.com/poe', $this->data()['source_url']);
            self::assertArrayNotHasKey('import_key', $this->data());
        }

        $this->request('GET', '/api/v1/news/'.$without);
        self::assertNull($this->data()['game']);
        self::assertNull($this->data()['source_url']);
    }

    public function testPublicGameFollowsGameChanges(): void
    {
        $game = $this->createGame('poe2');
        $id = $this->news(['status' => 'published', 'game_id' => $game]);
        $this->request('GET', '/api/v1/news/'.$id);
        $this->request('GET', '/api/v1/news');
        self::assertSame('Lineage 2', $this->gameOf($this->first())['name']);

        $this->admin('PUT', '/api/v1/admin/games/'.$game, ['slug' => 'poe2', 'name' => ['ru' => 'PoE 2'], 'is_active' => true]);
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame('PoE 2', $this->gameOf($this->data())['name'], 'Renaming the game resets the cached news.');
        $this->request('GET', '/api/v1/news');
        self::assertSame('PoE 2', $this->gameOf($this->first())['name']);

        $this->admin('PUT', '/api/v1/admin/games/'.$game, ['slug' => 'poe2', 'name' => ['ru' => 'PoE 2'], 'is_active' => false]);
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertNull($this->data()['game'], 'A switched off game is not shown.');
        $this->request('GET', '/api/v1/news');
        self::assertNull($this->first()['game']);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertSame($game, $this->data()['game_id'], 'Administration still sees the switched off game.');
        self::assertSame('poe2', $this->gameOf($this->data())['slug']);

        $this->admin('PUT', '/api/v1/admin/games/'.$game, ['slug' => 'poe2', 'name' => ['ru' => 'PoE 2'], 'is_active' => true]);
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertSame('poe2', $this->gameOf($this->data())['slug']);
    }

    public function testDeletingGameKeepsNewsWithoutGame(): void
    {
        $game = $this->createGame('poe2');
        $id = $this->news(['status' => 'published', 'game_id' => $game]);
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertNotNull($this->data()['game']);

        $this->admin('DELETE', '/api/v1/admin/games/'.$game);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', '/api/v1/news/'.$id);
        self::assertResponseIsSuccessful();
        self::assertNull($this->data()['game']);
        $this->admin('GET', '/api/v1/admin/news/'.$id);
        self::assertNull($this->data()['game_id']);
        self::assertNull($this->data()['game']);
    }

    public function testGameAndSourceDoNotChangeModifiedAt(): void
    {
        $game = $this->createGame('poe2');
        $id = $this->news(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00']);
        $this->pinContentChange($id);

        $this->admin('PUT', '/api/v1/admin/news/'.$id, $this->body(['status' => 'published', 'published_at' => '2026-01-01T00:00:00+00:00', 'game_id' => $game, 'source_url' => 'https://example.com']));
        self::assertResponseIsSuccessful();

        self::assertSame(self::PINNED, $this->modifiedAt($id));
    }

    public function testImportKeyIsUniqueAndNeverExposed(): void
    {
        $first = $this->news(['status' => 'published']);
        $second = $this->news(['status' => 'published']);
        $connection = $this->connection();
        $connection->executeStatement("UPDATE news SET import_key = 'poe-league' WHERE id = ?", [$first]);

        $this->request('GET', '/api/v1/news/'.$first);
        self::assertArrayNotHasKey('import_key', $this->data());
        $this->admin('GET', '/api/v1/admin/news/'.$first);
        self::assertArrayNotHasKey('import_key', $this->data());

        $this->expectException(UniqueConstraintViolationException::class);
        $connection->executeStatement("UPDATE news SET import_key = 'poe-league' WHERE id = ?", [$second]);
    }

    /**
     * @param array<mixed> $item
     *
     * @return array<mixed>
     */
    private function gameOf(array $item): array
    {
        self::assertIsArray($item['game'] ?? null);

        return $item['game'];
    }

    /**
     * @return array<mixed>
     */
    private function secondItem(): array
    {
        $item = $this->data()[1] ?? null;
        self::assertIsArray($item);

        return $item;
    }

    private const string PINNED = '2026-06-01T00:00:00+00:00';

    private function modifiedAt(int $id): string
    {
        $this->request('GET', '/api/v1/news/'.$id);
        self::assertResponseIsSuccessful();

        return $this->stringAt($this->data(), 'modified_at');
    }

    private function pinContentChange(int $id): void
    {
        $this->connection()->executeStatement("UPDATE news SET content_changed_at = '2026-06-01 00:00:00' WHERE id = ?", [$id]);
        static::getContainer()->get('app.tagged_cache')->clear();
    }

    /**
     * Formatting tags with different attributes, left open in many paragraphs (T-031).
     */
    private static function tooComplexHtml(): string
    {
        return implode('', array_map(static fn (int $number): string => '<p><b title='.$number.'>x', range(1, 1500)));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function body(array $overrides): array
    {
        return array_replace([
            'title' => ['ru' => 'Новость', 'en' => 'News'],
            'short_description' => ['ru' => 'Кратко', 'en' => 'Short'],
            'content' => ['ru' => 'Текст', 'en' => 'Text'],
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $seo
     *
     * @return array<mixed>
     */
    private function createWith(array $seo): array
    {
        $this->admin('POST', '/api/v1/admin/news', $this->body(['status' => 'draft', ...$seo]));
        self::assertResponseStatusCodeSame(201);

        return $this->data();
    }

    /**
     * @param array<mixed> $news
     *
     * @return array<mixed>
     */
    private function seoFields(array $news): array
    {
        return array_intersect_key($news, ['meta_title' => true, 'meta_description' => true, 'meta_keywords' => true]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function news(array $overrides): int
    {
        $this->admin('POST', '/api/v1/admin/news', $this->body($overrides));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
    }
}
