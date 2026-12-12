<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

/**
 * The "liked" flag of servers in the public catalog and server list (T-083): the cache is shared by all users,
 * the flag of the current user is added after reading it.
 */
final class ServerLikedFlagTest extends CatalogAdminTestCase
{
    private const string CATALOG = '/api/v1/games/lineage-2/catalog';
    private const string SERVERS = '/api/v1/games/lineage-2/servers';

    private int $gameId;
    private int $upcoming;
    private int $popular;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameId = $this->createGame();
        $this->upcoming = $this->createGroup($this->gameId, 'upcoming');
        $this->popular = $this->createGroup($this->gameId, 'popular');
    }

    public function testGuestGetsFalse(): void
    {
        $scryde = $this->placedServer('Scryde', [$this->upcoming, $this->popular]);
        $this->like($scryde, $this->userToken('first@example.com'));

        $this->request('GET', self::SERVERS);
        self::assertResponseIsSuccessful();
        self::assertSame([$scryde => false], $this->likedInServers());

        $this->request('GET', self::CATALOG);
        self::assertResponseIsSuccessful();
        self::assertSame(['popular' => [$scryde => false], 'upcoming' => [$scryde => false]], $this->likedInCatalog());
    }

    public function testUserSeesOwnLikesInCatalogAndServers(): void
    {
        $scryde = $this->placedServer('Scryde', [$this->upcoming, $this->popular]);
        $asterios = $this->placedServer('Asterios', [$this->upcoming]);
        $elmorelab = $this->placedServer('Elmorelab', [$this->popular]);
        $token = $this->userToken('first@example.com');

        $this->request('GET', self::SERVERS, token: $token);
        self::assertSame([$scryde => false, $asterios => false, $elmorelab => false], $this->likedInServers(), 'No likes yet.');

        $this->like($scryde, $token);
        $this->like($elmorelab, $token);

        $this->request('GET', self::SERVERS, token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame([$scryde => true, $asterios => false, $elmorelab => true], $this->likedInServers());
        $likesCounts = array_column($this->data(), 'likes_count', 'id');
        ksort($likesCounts);
        self::assertSame([$scryde => 1, $asterios => 0, $elmorelab => 1], $likesCounts, 'The counter is unchanged by the flag.');

        $this->request('GET', self::CATALOG, token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame([
            'popular' => [$scryde => true, $elmorelab => true],
            'upcoming' => [$scryde => true, $asterios => false],
        ], $this->likedInCatalog(), 'Every group of the catalog has the flag.');

        $this->request('GET', self::SERVERS.'?sort=name&order=asc&per_page=1&page=2', token: $token);
        self::assertSame([$elmorelab => true], $this->likedInServers(), 'Pages and sorting keep the flag.');

        $this->request('GET', self::SERVERS, token: $token, headers: ['Accept-Language' => 'en']);
        self::assertSame([$scryde => true, $asterios => false, $elmorelab => true], $this->likedInServers(), 'The flag does not depend on the language.');
    }

    public function testUsersInTurnDoNotSeeEachOtherLikesFromSharedCache(): void
    {
        $scryde = $this->placedServer('Scryde', [$this->upcoming, $this->popular]);
        $asterios = $this->placedServer('Asterios', [$this->upcoming]);
        $first = $this->userToken('first@example.com');
        $second = $this->userToken('second@example.com');
        $this->like($scryde, $first);
        $this->like($asterios, $second);

        $views = [
            'first' => [$first, [$scryde => true, $asterios => false]],
            'guest' => [null, [$scryde => false, $asterios => false]],
            'second' => [$second, [$scryde => false, $asterios => true]],
        ];

        foreach (['first', 'guest', 'second', 'first', 'second', 'guest'] as $step => $who) {
            [$token, $expected] = $views[$who];

            $this->request('GET', self::SERVERS, token: $token);
            self::assertResponseIsSuccessful();
            self::assertSame($expected, $this->likedInServers(), \sprintf('servers, step %d: %s', $step, $who));

            $this->request('GET', self::CATALOG, token: $token);
            self::assertResponseIsSuccessful();
            self::assertSame([
                'popular' => [$scryde => $expected[$scryde]],
                'upcoming' => [$scryde => $expected[$scryde], $asterios => $expected[$asterios]],
            ], $this->likedInCatalog(), \sprintf('catalog, step %d: %s', $step, $who));
        }
    }

    public function testSiteSessionCookieGivesFlagAndInvalidCookieActsAsGuest(): void
    {
        $scryde = $this->placedServer('Scryde', [$this->upcoming]);
        $this->like($scryde, $this->userToken('player@example.com'));

        $this->request('POST', '/api/v1/auth/session', ['email' => 'player@example.com', 'password' => 'player-password'], headers: ['X-CSRF-Protection' => '1']);
        self::assertResponseStatusCodeSame(204);

        $this->request('GET', self::SERVERS);
        self::assertSame([$scryde => true], $this->likedInServers());
        $this->request('GET', self::CATALOG);
        self::assertSame(['popular' => [], 'upcoming' => [$scryde => true]], $this->likedInCatalog());

        $this->connection()->executeStatement('DELETE FROM user_access_tokens');

        $this->request('GET', self::SERVERS);
        self::assertResponseIsSuccessful();
        self::assertSame([$scryde => false], $this->likedInServers(), 'A revoked cookie is a guest, not an error.');
        $this->request('GET', self::CATALOG);
        self::assertResponseIsSuccessful();
        self::assertSame(['popular' => [], 'upcoming' => [$scryde => false]], $this->likedInCatalog());
    }

    public function testQueryCountDoesNotGrowWithServers(): void
    {
        $token = $this->userToken('first@example.com');
        $this->likedPlacedServers(2, $token);
        $few = $this->queryCounts($token);

        $this->likedPlacedServers(6, $token, offset: 2);
        $many = $this->queryCounts($token);

        self::assertSame($few, $many, 'One lookup of likes per response, whatever the number of servers.');
        self::assertCount(8, $this->likedInServers());
    }

    /**
     * @param list<int> $groupIds
     */
    private function placedServer(string $name, array $groupIds): int
    {
        $serverId = $this->createServer($this->gameId, $name);

        foreach ($groupIds as $groupId) {
            $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($serverId, $groupId));
            self::assertResponseStatusCodeSame(201);
        }

        return $serverId;
    }

    private function likedPlacedServers(int $count, string $token, int $offset = 0): void
    {
        for ($number = $offset + 1; $number <= $offset + $count; ++$number) {
            $this->like($this->placedServer('Server '.$number, [$this->upcoming, $this->popular]), $token);
        }
    }

    private function like(int $serverId, string $token): void
    {
        $this->request('POST', '/api/v1/servers/'.$serverId.'/like', token: $token);
        self::assertResponseIsSuccessful();
    }

    /**
     * Database queries of a request of a signed-in user when the shared cache is already filled.
     *
     * @return array{catalog: int, servers: int}
     */
    private function queryCounts(string $token): array
    {
        $counts = [];

        foreach (['catalog' => self::CATALOG, 'servers' => self::SERVERS] as $name => $uri) {
            $this->request('GET', $uri);
            self::assertResponseIsSuccessful();

            $this->request('GET', $uri, token: $token);
            self::assertResponseIsSuccessful();
            $queries = static::getContainer()->get('doctrine.debug_data_holder');
            $counts[$name] = \count($queries->getData()['default'] ?? []);
            self::assertGreaterThan(0, $counts[$name], 'Queries of the request are recorded.');
        }

        return $counts;
    }

    /**
     * @return array<int, bool> liked by server id, ordered by id
     */
    private function likedInServers(): array
    {
        $liked = [];

        foreach ($this->data() as $server) {
            self::assertIsArray($server);
            self::assertIsBool($server['liked'] ?? null);
            $liked[$this->intAt($server, 'id')] = $server['liked'];
        }

        ksort($liked);

        return $liked;
    }

    /**
     * @return array<string, array<int, bool>> liked by server id by group code, ordered by code and id
     */
    private function likedInCatalog(): array
    {
        $groups = $this->data()['groups'] ?? null;
        self::assertIsArray($groups);
        $liked = [];

        foreach ($groups as $group) {
            self::assertIsArray($group);
            self::assertIsArray($group['servers']);
            $code = $this->stringAt($group, 'code');
            $liked[$code] = [];

            foreach ($group['servers'] as $entry) {
                self::assertIsArray($entry);
                self::assertIsArray($entry['server']);
                self::assertIsBool($entry['server']['liked'] ?? null);
                $liked[$code][$this->intAt($entry['server'], 'id')] = $entry['server']['liked'];
            }

            ksort($liked[$code]);
        }

        ksort($liked);

        return $liked;
    }
}
