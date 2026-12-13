<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\Catalog\CatalogAdminTestCase;

final class UsersDashboardAndLogTest extends CatalogAdminTestCase
{
    public function testBlockingSignsUserOutAndPreventsLogin(): void
    {
        $root = $this->administratorToken();
        $userToken = $this->userToken('player@example.com');
        $this->userToken('other@example.com');

        $this->request('GET', '/api/v1/admin/users?search=PLAYER', token: $root);
        self::assertSame(['player@example.com'], array_column($this->data(), 'email'));
        $userId = $this->intAt($this->first(), 'id');

        $this->request('GET', '/api/v1/admin/users?search=%20PLAYER%20', token: $root);
        self::assertSame(['player@example.com'], array_column($this->data(), 'email'));

        $this->request('GET', '/api/v1/admin/users?search=%20', token: $root);
        self::assertCount(2, $this->data());

        $this->request('POST', '/api/v1/admin/users/'.$userId.'/block', token: $root);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->data()['is_blocked']);

        $this->request('GET', '/api/v1/auth/me', token: $userToken);
        self::assertResponseStatusCodeSame(401);

        $this->request('POST', '/api/v1/auth/login', ['email' => 'player@example.com', 'password' => 'player-password']);
        self::assertResponseStatusCodeSame(403);

        $this->request('POST', '/api/v1/admin/users/'.$userId.'/unblock', token: $root);
        self::assertFalse($this->data()['is_blocked']);
        $this->request('POST', '/api/v1/auth/login', ['email' => 'player@example.com', 'password' => 'player-password']);
        self::assertResponseIsSuccessful();

        $this->admin('GET', '/api/v1/admin/users');
        self::assertResponseStatusCodeSame(403, 'Editors cannot manage users.');
    }

    public function testDashboardCounts(): void
    {
        $gameId = $this->createGame();
        $groupId = $this->createGroup($gameId);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->createServer($gameId, 'A'), $groupId));
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->createServer($gameId, 'B'), $groupId));
        $this->admin('POST', '/api/v1/admin/placements/'.$this->intAt($this->data(), 'id').'/disable');
        $this->userToken('player@example.com');
        $this->request('POST', '/api/v1/feedback', ['email' => 'player@example.com', 'subject' => 'S', 'message' => 'M']);

        $this->request('GET', '/api/v1/admin/dashboard', token: $this->administratorToken());

        self::assertResponseIsSuccessful();
        self::assertSame([
            'games' => 1,
            'servers' => 2,
            'active_placements' => 1,
            'disabled_placements' => 1,
            'news' => 0,
            'users' => 1,
            'new_feedback' => 1,
        ], $this->data());
    }

    public function testDashboardHidesUserCountFromEditors(): void
    {
        $this->createGame();
        $this->userToken('player@example.com');

        $this->admin('GET', '/api/v1/admin/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'games' => 1,
            'servers' => 0,
            'active_placements' => 0,
            'disabled_placements' => 0,
            'news' => 0,
            'users' => null,
            'new_feedback' => 0,
        ], $this->data(), 'The Users section is administrator-only, so editors do not get the user count.');
    }

    public function testChangesAreLogged(): void
    {
        $root = $this->administratorToken();
        $gameId = $this->createGame();
        $this->admin('GET', '/api/v1/admin/games');
        $this->admin('POST', '/api/v1/admin/games', ['slug' => 'Bad Slug', 'name' => ['ru' => 'x']]);
        $this->admin('DELETE', '/api/v1/admin/games/'.$gameId);

        $this->request('GET', '/api/v1/admin/action-log', token: $root);

        self::assertResponseIsSuccessful();
        $entries = array_map(
            static fn (mixed $entry): array => \is_array($entry) ? [$entry['method'] ?? null, $entry['path'] ?? null, $entry['status_code'] ?? null] : [],
            $this->data(),
        );
        self::assertSame([
            ['DELETE', '/api/v1/admin/games/'.$gameId, 204],
            ['POST', '/api/v1/admin/games', 201],
        ], $entries, 'Reads, failed requests and sign-ins are not logged.');

        $editorEntry = $this->data()[0] ?? [];
        self::assertIsArray($editorEntry);
        self::assertSame('editor@example.com', \is_array($editorEntry['admin'] ?? null) ? $editorEntry['admin']['email'] : null);

        $this->admin('GET', '/api/v1/admin/action-log');
        self::assertResponseStatusCodeSame(403);
    }
}
