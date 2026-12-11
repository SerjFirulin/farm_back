<?php

declare(strict_types=1);

namespace App\Tests\Functional\News;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class NewsTest extends CatalogAdminTestCase
{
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
        self::assertEqualsCanonicalizing($listed + ['content' => 'Text'], $this->data(), 'Same fields as in the list, plus the text.');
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

    public function testPublicListDoesNotCarryTextsAndIsSmall(): void
    {
        $text = str_repeat('Я😀<&>"\'', 14000);
        $this->news(['status' => 'published', 'content' => ['ru' => $text, 'en' => $text]]);
        $connection = $this->connection();
        $columns = $connection->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'news' AND table_schema = current_schema() AND column_name <> 'id'");
        $list = implode(', ', array_map(static fn (mixed $column): string => \is_string($column) ? $column : '', $columns));
        $connection->executeStatement(\sprintf('INSERT INTO news (%s) SELECT %s FROM news CROSS JOIN generate_series(1, 99)', $list, $list));

        foreach (['ru', 'en'] as $locale) {
            $this->request('GET', '/api/v1/news?per_page=100', headers: ['Accept-Language' => $locale]);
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
        self::assertLessThan(128 * 1024 * 1024, memory_get_peak_usage(true), 'The list of 100 long news fits in 128 MB.');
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
