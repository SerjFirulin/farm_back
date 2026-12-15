<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

final class PlacementAdminTest extends CatalogAdminTestCase
{
    private int $gameId;
    private int $serverId;
    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gameId = $this->createGame();
        $this->serverId = $this->createServer($this->gameId);
        $this->groupId = $this->createGroup($this->gameId);
    }

    public function testCreatePremiumPlacement(): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, ['type' => 'premium', 'position' => 1]));

        self::assertResponseStatusCodeSame(201);
        $placement = $this->data();
        self::assertSame('premium', $placement['type']);
        self::assertSame(1, $placement['position']);
        self::assertSame('active', $placement['status']);
        self::assertArrayNotHasKey('price', $placement);
        self::assertSame(['id' => $this->serverId, 'name' => 'Scryde'], $placement['server']);
        self::assertSame(['id' => $this->groupId, 'code' => 'upcoming', 'title' => ['ru' => 'Скоро откроются']], $placement['group']);
    }

    public function testValidatesTerms(): void
    {
        $cases = [
            'premium_position_required' => ['type' => 'premium'],
            'standard_position_not_allowed' => ['position' => 3],
            'invalid_placement_term' => ['expires_at' => (new \DateTimeImmutable('-2 days'))->format(\DATE_ATOM)],
            'placement_expired' => [
                'starts_at' => (new \DateTimeImmutable('-10 days'))->format(\DATE_ATOM),
                'expires_at' => (new \DateTimeImmutable('-1 hour'))->format(\DATE_ATOM),
            ],
        ];

        foreach ($cases as $code => $overrides) {
            $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, $overrides));

            self::assertResponseStatusCodeSame(422, $code);
            self::assertSame($code, $this->errorCode());
        }

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, ['type' => 'gold', 'position' => 0]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['type', 'position'], $this->violationFields());
    }

    public function testGroupMustBelongToServerGame(): void
    {
        $otherGroup = $this->createGroup($this->createGame('minecraft'));

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $otherGroup));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('group_game_mismatch', $this->errorCode());
    }

    public function testOneActivePlacementPerServerAndGroup(): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId));
        $firstId = $this->intAt($this->data(), 'id');

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('active_placement_exists', $this->errorCode());

        $this->admin('POST', '/api/v1/admin/placements/'.$firstId.'/disable');
        self::assertResponseIsSuccessful();
        self::assertSame('disabled', $this->data()['status']);

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId));
        self::assertResponseStatusCodeSame(201);

        $this->admin('POST', '/api/v1/admin/placements/'.$firstId.'/enable');
        self::assertResponseStatusCodeSame(409);
        self::assertSame('active_placement_exists', $this->errorCode());
    }

    public function testSameServerInSeveralGroupsWithOwnPositions(): void
    {
        $popular = $this->createGroup($this->gameId, 'popular');

        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, ['type' => 'premium', 'position' => 1]));
        self::assertResponseStatusCodeSame(201);
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $popular, ['type' => 'premium', 'position' => 3]));
        self::assertResponseStatusCodeSame(201);

        $this->admin('GET', '/api/v1/admin/placements?server_id='.$this->serverId);
        $placements = $this->data();
        self::assertSame([3, 1], array_column($placements, 'position'));
    }

    public function testExtendExpiredPlacementAndEnableIt(): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId));
        $id = $this->intAt($this->data(), 'id');
        $this->admin('POST', '/api/v1/admin/placements/'.$id.'/disable');
        $this->connection()->executeStatement("UPDATE placements SET expires_at = NOW() - INTERVAL '1 hour'");

        $this->admin('POST', '/api/v1/admin/placements/'.$id.'/enable');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('placement_expired', $this->errorCode());

        $newExpiry = new \DateTimeImmutable('+60 days');
        $this->admin('PUT', '/api/v1/admin/placements/'.$id, $this->placementBody($this->serverId, $this->groupId, ['expires_at' => $newExpiry->format(\DATE_ATOM)]));
        self::assertResponseIsSuccessful();

        $this->admin('POST', '/api/v1/admin/placements/'.$id.'/enable');
        self::assertResponseIsSuccessful();
        self::assertSame('active', $this->data()['status']);
    }

    /**
     * T-144: starts_at and expires_at opt in to the loose date parser explicitly, so the form format with
     * milliseconds and a date without an offset (as UTC) are accepted as before, without a symfony/serializer
     * deprecation (9.0 would reject them otherwise).
     */
    public function testParsesTermDateFormatsWithoutDeprecation(): void
    {
        $formats = [
            ['2030-12-01T07:00:00.000Z', '2031-12-01T07:00:00.000Z'],
            ['2030-12-01T07:00:00', '2031-12-01T07:00:00'],
            ['2030-12-01T07:00:00+00:00', '2031-12-01T07:00:00+00:00'],
        ];
        $id = 0;

        $deprecations = $this->looseDateParseDeprecations(function () use ($formats, &$id): void {
            foreach ($formats as [$startsAt, $expiresAt]) {
                $body = $this->placementBody($this->serverId, $this->groupId, ['starts_at' => $startsAt, 'expires_at' => $expiresAt]);

                if (0 === $id) {
                    $this->admin('POST', '/api/v1/admin/placements', $body);
                    self::assertResponseStatusCodeSame(201, $startsAt);
                    $id = $this->intAt($this->data(), 'id');
                } else {
                    $this->admin('PUT', '/api/v1/admin/placements/'.$id, $body);
                    self::assertResponseIsSuccessful();
                }

                self::assertSame('2030-12-01T07:00:00+00:00', $this->data()['starts_at'], $startsAt);
                self::assertSame('2031-12-01T07:00:00+00:00', $this->data()['expires_at'], $expiresAt);
            }

            foreach (['starts_at', 'expires_at'] as $field) {
                $this->admin('PUT', '/api/v1/admin/placements/'.$id, $this->placementBody($this->serverId, $this->groupId, [$field => '2026-13-01']));
                self::assertResponseStatusCodeSame(422, $field);
                self::assertSame('validation_failed', $this->errorCode());
                self::assertSame([$field], $this->violationFields());
            }
        });

        self::assertSame([], $deprecations);
    }

    public function testListFiltersByStatus(): void
    {
        $popular = $this->createGroup($this->gameId, 'popular');
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId));
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $popular));
        $this->admin('POST', '/api/v1/admin/placements/'.$this->intAt($this->data(), 'id').'/disable');

        $this->admin('GET', '/api/v1/admin/placements?status=disabled');
        self::assertSame(['popular'], array_column(array_column($this->data(), 'group'), 'code'));

        $this->admin('GET', '/api/v1/admin/placements?status=expired');
        self::assertResponseStatusCodeSame(422);
    }
}
