<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

/**
 * Every response of the admin API, errors included, is "no-store" (T-115).
 * The public API keeps the framework default. The parent creates the editor editor@example.com.
 */
final class AdminResponseCacheTest extends CatalogAdminTestCase
{
    private const string NO_STORE = 'no-store, private';

    public function testSuccessfulAdminResponsesAreNotStored(): void
    {
        $root = $this->administratorToken();

        foreach (['/api/v1/admin/dashboard', '/api/v1/admin/users', '/api/v1/admin/news'] as $path) {
            $this->request('GET', $path, token: $root);

            self::assertResponseStatusCodeSame(200, $path);
            self::assertResponseHeaderSame('Cache-Control', self::NO_STORE, $path);
        }

        $this->admin('GET', '/api/v1/admin/news');
        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);
    }

    public function testAdminErrorsAreNotStored(): void
    {
        $this->request('GET', '/api/v1/admin/dashboard');
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);

        $this->admin('GET', '/api/v1/admin/users');
        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);

        $this->admin('GET', '/api/v1/admin/news/999999');
        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);

        $this->admin('GET', '/api/v1/admin/no-such-section');
        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);

        $this->admin('POST', '/api/v1/admin/games', ['slug' => '', 'name' => []]);
        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Cache-Control', self::NO_STORE);
    }

    public function testPublicResponsesKeepTheirCacheControl(): void
    {
        $this->createGame();

        foreach (['/api/v1/games', '/api/v1/games/lineage-2', '/api/v1/news'] as $path) {
            $this->request('GET', $path);

            self::assertResponseStatusCodeSame(200, $path);
            self::assertResponseHeaderSame('Cache-Control', 'no-cache, private', $path);
        }

        $this->request('GET', '/api/v1/games/no-such-game');
        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Cache-Control', 'no-cache, private');

        $this->request('GET', '/api/v1/administration');
        self::assertResponseHeaderSame('Cache-Control', 'no-cache, private', 'Only the /api/v1/admin prefix is matched, not any path starting with it.');
    }
}
