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
}
