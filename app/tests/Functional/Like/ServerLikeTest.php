<?php

declare(strict_types=1);

namespace App\Tests\Functional\Like;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class ServerLikeTest extends CatalogAdminTestCase
{
    private int $gameId;
    private int $serverId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameId = $this->createGame();
        $this->serverId = $this->createServer($this->gameId);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->createGroup($this->gameId)));
        self::assertResponseStatusCodeSame(201);
    }

    public function testUserLikesServerOnce(): void
    {
        $token = $this->userToken('first@example.com');

        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['likes_count' => 1, 'liked' => true], $this->data());

        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('already_liked', $this->errorCode());

        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $this->userToken('second@example.com'));
        self::assertSame(['likes_count' => 2, 'liked' => true], $this->data());
        self::assertSame([2], $this->connection()->fetchFirstColumn('SELECT likes_count FROM servers WHERE id = ?', [$this->serverId]));
        self::assertSame([1, 2], $this->connection()->fetchFirstColumn('SELECT user_id FROM server_likes ORDER BY user_id'));
    }

    public function testLikeAddsToCounterSetByAdministratorAndRefreshesCatalog(): void
    {
        $this->admin('PUT', '/api/v1/admin/servers/'.$this->serverId, ['name' => 'Scryde', 'url' => 'https://example.com', 'likes_count' => 500]);
        $this->request('GET', '/api/v1/games/lineage-2/servers');
        self::assertSame([500], array_column($this->data(), 'likes_count'));

        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $this->userToken('first@example.com'));
        self::assertSame(501, $this->data()['likes_count']);

        $this->request('GET', '/api/v1/games/lineage-2/servers');
        self::assertSame([501], array_column($this->data(), 'likes_count'));
    }

    public function testRequiresUserToken(): void
    {
        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like');
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $this->adminToken);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_token', $this->errorCode());
    }

    public function testLikeLimitIsCountedPerIp(): void
    {
        $token = $this->userToken('first@example.com');

        // 30 per minute: the first request likes, the rest are answered 409 but still count.
        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->likeFrom('203.0.113.1', $token);
            self::assertResponseStatusCodeSame(1 === $attempt ? 200 : 409);
        }

        $this->likeFrom('203.0.113.1', $token);
        self::assertResponseStatusCodeSame(429);

        $this->likeFrom('203.0.113.2', $this->userToken('second@example.com'));
        self::assertResponseStatusCodeSame(200, 'Another IP has its own counter.');
    }

    public function testLikeLimitIsSharedWithinIpv6Network(): void
    {
        $token = $this->userToken('first@example.com');

        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->likeFrom('2001:db8:1:1::'.dechex($attempt), $token);
            self::assertResponseStatusCodeSame(1 === $attempt ? 200 : 409);
        }

        $this->likeFrom('2001:db8:1:1::ffff', $token);
        self::assertResponseStatusCodeSame(429, 'The same /64 network shares the counter.');

        $this->likeFrom('2001:db8:1:2::1', $this->userToken('second@example.com'));
        self::assertResponseStatusCodeSame(200, 'Another /64 network has its own counter.');
    }

    public function testServersNotShownInCatalogCannotBeLiked(): void
    {
        $token = $this->userToken('first@example.com');
        $hidden = $this->createServer($this->gameId, 'Without placement');

        $this->request('POST', '/api/v1/servers/'.$hidden.'/like', token: $token);
        self::assertResponseStatusCodeSame(404);

        $this->request('POST', '/api/v1/servers/999/like', token: $token);
        self::assertResponseStatusCodeSame(404);

        $this->admin('PUT', '/api/v1/admin/servers/'.$this->serverId, ['name' => 'Scryde', 'url' => 'https://example.com', 'is_active' => false]);
        $this->request('POST', '/api/v1/servers/'.$this->serverId.'/like', token: $token);
        self::assertResponseStatusCodeSame(404);
    }

    private function likeFrom(string $ip, string $token): void
    {
        $this->client->request('POST', '/api/v1/servers/'.$this->serverId.'/like', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'REMOTE_ADDR' => $ip,
        ]);
    }
}
