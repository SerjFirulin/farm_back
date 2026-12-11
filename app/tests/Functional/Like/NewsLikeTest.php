<?php

declare(strict_types=1);

namespace App\Tests\Functional\Like;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class NewsLikeTest extends CatalogAdminTestCase
{
    private int $newsId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->newsId = $this->createNews(['status' => 'published']);
    }

    public function testEachUserLikesOnceAndCounterGrows(): void
    {
        $first = $this->userToken('first@example.com');
        $second = $this->userToken('second@example.com');

        $this->like($this->newsId, $first);
        self::assertSame(['likes_count' => 1, 'liked' => true], $this->data());

        $this->like($this->newsId, $second);
        self::assertSame(['likes_count' => 2, 'liked' => true], $this->data());

        $this->like($this->newsId, $second);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('already_liked', $this->errorCode());

        self::assertSame([2], $this->connection()->fetchFirstColumn('SELECT likes_count FROM news WHERE id = ?', [$this->newsId]));
        self::assertSame([1, 2], $this->connection()->fetchFirstColumn('SELECT user_id FROM news_likes WHERE news_id = ? ORDER BY user_id', [$this->newsId]));
    }

    public function testRejectedRepeatDoesNotChangeCounter(): void
    {
        $token = $this->userToken('first@example.com');

        $this->like($this->newsId, $token);
        $this->like($this->newsId, $token);
        $this->like($this->newsId, $token);

        self::assertSame([1], $this->connection()->fetchFirstColumn('SELECT likes_count FROM news WHERE id = ?', [$this->newsId]));
        self::assertSame([1], $this->connection()->fetchFirstColumn('SELECT COUNT(*) FROM news_likes'));
    }

    public function testOnlyPublishedNewsCanBeLiked(): void
    {
        $token = $this->userToken('first@example.com');
        $scheduled = $this->createNews(['status' => 'published', 'published_at' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM)]);
        $draft = $this->createNews(['status' => 'draft']);

        foreach ([$scheduled, $draft, 999999] as $id) {
            $this->like($id, $token);

            self::assertResponseStatusCodeSame(404, 'News '.$id);
            self::assertSame('not_found', $this->errorCode());
        }

        self::assertSame([0], $this->connection()->fetchFirstColumn('SELECT COUNT(*) FROM news_likes'));
    }

    public function testNewsUnpublishedAfterLikeCannotGetMoreLikes(): void
    {
        $this->like($this->newsId, $this->userToken('first@example.com'));
        self::assertResponseIsSuccessful();

        $this->admin('PUT', '/api/v1/admin/news/'.$this->newsId, $this->body(['status' => 'draft']));
        self::assertResponseIsSuccessful();

        $this->like($this->newsId, $this->userToken('second@example.com'));
        self::assertResponseStatusCodeSame(404);
    }

    public function testRequiresUserToken(): void
    {
        $this->request('POST', '/api/v1/news/'.$this->newsId.'/like');
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', '/api/v1/news/'.$this->newsId.'/like', token: $this->adminToken);
        self::assertResponseStatusCodeSame(401, 'An administrator token is not a site user token.');

        $this->request('POST', '/api/v1/news/'.$this->newsId.'/like', token: 'garbage');
        self::assertResponseStatusCodeSame(401);

        self::assertSame([0], $this->connection()->fetchFirstColumn('SELECT COUNT(*) FROM news_likes'));
    }

    public function testBlockedUserCannotLike(): void
    {
        $token = $this->userToken('first@example.com');
        $administrator = $this->administratorToken();
        $this->request('GET', '/api/v1/admin/users', token: $administrator);
        $userId = $this->intAt($this->first(), 'id');

        $this->request('POST', '/api/v1/admin/users/'.$userId.'/block', token: $administrator);
        self::assertResponseIsSuccessful();

        $this->like($this->newsId, $token);

        self::assertResponseStatusCodeSame(401);
        self::assertSame([0], $this->connection()->fetchFirstColumn('SELECT likes_count FROM news WHERE id = ?', [$this->newsId]));
    }

    public function testLikeEndpointsOnlyAcceptPost(): void
    {
        $token = $this->userToken('first@example.com');

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->request($method, '/api/v1/news/'.$this->newsId.'/like', token: $token);

            self::assertResponseStatusCodeSame(405, $method);
        }
    }

    public function testNewsAndServerLikesShareOneLimitPerClient(): void
    {
        $token = $this->userToken('first@example.com');

        // 30 per minute for both endpoints together: the first request likes, the rest are answered 409 but still count.
        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->likeFrom('203.0.113.7', '/api/v1/news/'.$this->newsId.'/like', $token);
            self::assertResponseStatusCodeSame(1 === $attempt ? 200 : 409);
        }

        $this->likeFrom('203.0.113.7', '/api/v1/servers/1/like', $token);
        self::assertResponseStatusCodeSame(429, 'The server endpoint uses the same counter as the news endpoint.');

        $this->likeFrom('203.0.113.8', '/api/v1/news/'.$this->newsId.'/like', $this->userToken('second@example.com'));
        self::assertResponseStatusCodeSame(200, 'Another client has its own counter.');
    }

    private function like(int $newsId, string $token): void
    {
        $this->request('POST', '/api/v1/news/'.$newsId.'/like', token: $token);
    }

    private function likeFrom(string $ip, string $uri, string $token): void
    {
        $this->client->request('POST', $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'REMOTE_ADDR' => $ip,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createNews(array $overrides): int
    {
        $this->admin('POST', '/api/v1/admin/news', $this->body($overrides));
        self::assertResponseStatusCodeSame(201);

        return $this->intAt($this->data(), 'id');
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
}
