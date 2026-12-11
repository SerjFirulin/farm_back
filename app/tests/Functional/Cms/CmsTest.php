<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cms;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class CmsTest extends CatalogAdminTestCase
{
    public function testPagesAreManagedAndPublishedInRequestLanguage(): void
    {
        $this->admin('POST', '/api/v1/admin/pages', [
            'slug' => 'rules',
            'title' => ['ru' => 'Правила', 'en' => 'Rules'],
            'content' => ['ru' => 'Текст правил'],
            'status' => 'draft',
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->intAt($this->data(), 'id');

        $this->request('GET', '/api/v1/pages/rules');
        self::assertResponseStatusCodeSame(404, 'Drafts are not public.');

        $this->admin('PUT', '/api/v1/admin/pages/'.$id, [
            'slug' => 'rules',
            'title' => ['ru' => 'Правила', 'en' => 'Rules'],
            'content' => ['ru' => 'Текст правил'],
            'status' => 'published',
        ]);
        self::assertResponseIsSuccessful();

        $this->request('GET', '/api/v1/pages/rules', headers: ['Accept-Language' => 'en']);
        self::assertResponseIsSuccessful();
        $page = $this->data();
        self::assertSame('Rules', $page['title']);
        self::assertSame('Текст правил', $page['content'], 'Falls back to the main language.');

        $this->admin('POST', '/api/v1/admin/pages', ['slug' => 'rules', 'title' => ['ru' => 'Дубль'], 'content' => ['ru' => 'x'], 'status' => 'draft']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('page_slug_taken', $this->errorCode());

        $this->admin('DELETE', '/api/v1/admin/pages/'.$id);
        self::assertResponseStatusCodeSame(204);
        $this->request('GET', '/api/v1/pages/rules');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPublishedPagesAreListedInRequestLanguage(): void
    {
        $this->request('GET', '/api/v1/pages');
        self::assertResponseIsSuccessful();
        self::assertSame('{"data":[]}', $this->client->getResponse()->getContent());

        $page = ['content' => ['ru' => 'Текст'], 'status' => 'published'];
        $this->admin('POST', '/api/v1/admin/pages', [...$page, 'slug' => 'about', 'title' => ['ru' => 'О проекте', 'en' => 'About']]);
        $aboutId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/pages', [...$page, 'slug' => 'draft', 'title' => ['ru' => 'Черновик'], 'status' => 'draft']);
        $this->admin('POST', '/api/v1/admin/pages', [...$page, 'slug' => 'rules', 'title' => ['ru' => 'Правила']]);
        $rulesId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/pages', [...$page, 'slug' => 'contacts', 'title' => ['ru' => 'Контакты', 'en' => 'Contacts']]);
        self::assertResponseStatusCodeSame(201);

        $expected = [
            'ru' => [['slug' => 'about', 'title' => 'О проекте'], ['slug' => 'rules', 'title' => 'Правила'], ['slug' => 'contacts', 'title' => 'Контакты']],
            'en' => [['slug' => 'about', 'title' => 'About'], ['slug' => 'rules', 'title' => 'Правила'], ['slug' => 'contacts', 'title' => 'Contacts']],
        ];
        foreach ($expected as $locale => $pages) {
            foreach (['first request', 'cached'] as $attempt) {
                $this->request('GET', '/api/v1/pages', headers: ['Accept-Language' => $locale]);
                self::assertResponseIsSuccessful();
                self::assertSame($pages, $this->data(), $locale.', '.$attempt);
            }
        }

        $this->admin('PUT', '/api/v1/admin/pages/'.$aboutId, [...$page, 'slug' => 'about', 'title' => ['ru' => 'О проекте'], 'status' => 'draft']);
        self::assertResponseIsSuccessful();
        $this->admin('DELETE', '/api/v1/admin/pages/'.$rulesId);
        self::assertResponseStatusCodeSame(204);

        foreach (['ru' => 'Контакты', 'en' => 'Contacts'] as $locale => $title) {
            $this->request('GET', '/api/v1/pages', headers: ['Accept-Language' => $locale]);
            self::assertSame([['slug' => 'contacts', 'title' => $title]], $this->data(), 'Cache was reset.');
        }
    }

    public function testPublicContentIsSanitizedAndStoredContentIsNot(): void
    {
        $content = [
            'ru' => '<p>О <strong>проекте</strong></p><img src="data:," onerror="void 0"><script>void 0</script>',
            'en' => '<p><a href="javascript:void 0">About</a></p><iframe src="/admin"></iframe><svg onload="void 0"></svg>',
        ];
        $public = [
            'ru' => '<p>О <strong>проекте</strong></p><img src="data:," />',
            'en' => '<p><a>About</a></p>',
        ];
        $this->admin('POST', '/api/v1/admin/pages', ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => $content, 'status' => 'published']);
        self::assertResponseStatusCodeSame(201);
        $pageId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'intro', 'content' => $content]);
        self::assertResponseStatusCodeSame(201);
        $blockId = $this->intAt($this->data(), 'id');

        foreach ($public as $locale => $expected) {
            foreach (['first request', 'cached'] as $attempt) {
                $this->request('GET', '/api/v1/pages/about', headers: ['Accept-Language' => $locale]);
                self::assertSame($expected, $this->data()['content'], $attempt);
                $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => $locale]);
                self::assertSame($expected, $this->first()['content'], $attempt);
            }
        }

        $this->admin('GET', '/api/v1/admin/pages/'.$pageId);
        self::assertSame($content, $this->data()['content']);
        $this->admin('GET', '/api/v1/admin/content-blocks/'.$blockId);
        self::assertSame($content, $this->data()['content']);
    }

    public function testTooComplexHtmlIsRejectedInContent(): void
    {
        $complex = self::tooComplexHtml();
        $page = ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => ['ru' => 'Текст'], 'status' => 'published'];
        $this->admin('POST', '/api/v1/admin/pages', $page);
        $pageId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'intro', 'content' => ['ru' => 'Текст']]);
        $blockId = $this->intAt($this->data(), 'id');

        foreach (['ru', 'en'] as $language) {
            $content = ['ru' => 'Текст', $language => $complex];
            $requests = [
                ['POST', '/api/v1/admin/pages', [...$page, 'slug' => 'rules', 'content' => $content]],
                ['PUT', '/api/v1/admin/pages/'.$pageId, [...$page, 'content' => $content]],
                ['POST', '/api/v1/admin/content-blocks', ['code' => 'outro', 'content' => $content]],
                ['PUT', '/api/v1/admin/content-blocks/'.$blockId, ['code' => 'intro', 'content' => $content]],
            ];

            foreach ($requests as [$method, $uri, $body]) {
                $this->admin($method, $uri, $body);
                self::assertResponseStatusCodeSame(422);
                self::assertSame('validation_failed', $this->errorCode());
                self::assertSame(['content.'.$language], $this->violationFields());
            }
        }

        $this->admin('GET', '/api/v1/admin/pages');
        self::assertSame([$pageId], array_column($this->data(), 'id'));
        self::assertSame(['ru' => 'Текст'], $this->first()['content']);
        $this->admin('GET', '/api/v1/admin/content-blocks');
        self::assertSame([$blockId], array_column($this->data(), 'id'));
        self::assertSame(['ru' => 'Текст'], $this->first()['content']);
    }

    public function testStoredTooComplexHtmlIsShownAsText(): void
    {
        $this->admin('POST', '/api/v1/admin/pages', ['slug' => 'about', 'title' => ['ru' => 'О проекте'], 'content' => ['ru' => 'Текст'], 'status' => 'published']);
        $pageId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'intro', 'content' => ['ru' => 'Текст'], 'position' => 1]);
        $blockId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'outro', 'content' => ['ru' => 'Низ'], 'position' => 2]);
        $content = ['ru' => self::tooComplexHtml(), 'en' => '<p>Text</p>'];
        $json = json_encode($content, \JSON_THROW_ON_ERROR);
        $this->connection()->executeStatement('UPDATE cms_pages SET content = ? WHERE id = ?', [$json, $pageId]);
        $this->connection()->executeStatement('UPDATE cms_content_blocks SET content = ? WHERE id = ?', [$json, $blockId]);
        $text = '<div>'.implode(' ', array_fill(0, 1500, 'x')).'</div>';

        foreach (['first request', 'cached'] as $attempt) {
            $this->request('GET', '/api/v1/pages/about', headers: ['Accept-Language' => 'ru']);
            self::assertResponseIsSuccessful();
            self::assertSame($text, $this->data()['content'], $attempt);
            $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => 'ru']);
            self::assertResponseIsSuccessful();
            self::assertSame([$text, 'Низ'], array_column($this->data(), 'content'), $attempt);
            $this->request('GET', '/api/v1/pages/about', headers: ['Accept-Language' => 'en']);
            self::assertSame('<p>Text</p>', $this->data()['content'], $attempt);
        }

        $this->admin('GET', '/api/v1/admin/pages/'.$pageId);
        self::assertSame($content, $this->data()['content'], 'The stored text is not changed.');
        $this->admin('GET', '/api/v1/admin/content-blocks/'.$blockId);
        self::assertSame($content, $this->data()['content'], 'The stored text is not changed.');
    }

    public function testPlainTextIsNotChanged(): void
    {
        $text = "R&D: 1 < 2 > 0 &amp;\nвторая строка";
        $this->admin('POST', '/api/v1/admin/pages', ['slug' => 'rules', 'title' => ['ru' => 'Правила'], 'content' => ['ru' => $text], 'status' => 'published']);
        self::assertResponseStatusCodeSame(201);

        $this->request('GET', '/api/v1/pages/rules');
        self::assertSame($text, $this->data()['content']);
    }

    public function testRejectsPageSlugAndBlockCodeWithTrailingNewline(): void
    {
        $this->admin('POST', '/api/v1/admin/pages', ['slug' => "newline-page\n", 'title' => ['ru' => 'X'], 'content' => ['ru' => 'x'], 'status' => 'draft']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_slug', $this->errorCode());

        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => "bad_code\n"]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_block_code', $this->errorCode());
    }

    public function testContentBlocks(): void
    {
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'home_outro', 'content' => ['ru' => 'Низ'], 'position' => 2]);
        self::assertResponseStatusCodeSame(201);
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'home_intro', 'title' => ['ru' => 'Добро пожаловать', 'en' => 'Welcome'], 'position' => 1]);
        $introId = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'hidden', 'is_active' => false]);

        $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => 'en']);
        self::assertSame(['home_intro', 'home_outro'], array_column($this->data(), 'code'));
        self::assertSame('Welcome', $this->first()['title']);

        $this->admin('PUT', '/api/v1/admin/content-blocks/'.$introId, ['code' => 'home_intro', 'title' => ['ru' => 'Привет'], 'position' => 1]);
        $this->request('GET', '/api/v1/content-blocks', headers: ['Accept-Language' => 'ru']);
        self::assertSame('Привет', $this->first()['title'], 'Cache was reset.');

        $this->admin('POST', '/api/v1/admin/content-blocks', ['code' => 'Bad Code']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid_block_code', $this->errorCode());
    }

    /**
     * Formatting tags with different attributes, left open in many paragraphs (T-031).
     */
    private static function tooComplexHtml(): string
    {
        return implode('', array_map(static fn (int $number): string => '<p><b title='.$number.'>x', range(1, 1500)));
    }
}
