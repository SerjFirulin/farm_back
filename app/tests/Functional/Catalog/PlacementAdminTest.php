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

    /**
     * T-149: PHP moves a date that does not exist to another one (2031-02-31 to 2031-03-03) instead of failing,
     * so the placement started or expired on another day than the one entered. Such a date gives 422 by its field.
     */
    public function testRejectsTermDatesThatDoNotExist(): void
    {
        $terms = ['starts_at' => '2030-12-01T07:00:00+00:00', 'expires_at' => '2031-12-01T07:00:00+00:00'];
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, $terms));
        self::assertResponseStatusCodeSame(201);
        $id = $this->intAt($this->data(), 'id');
        // Moved by PHP, each date still keeps starts_at before expires_at, so only the check of the date can fail.
        $dates = [
            '2031-02-31T07:00:00+00:00', '2031-02-29T07:00:00.000Z', '2031-04-31T10:00:00+03:00', '2031-02-30T10:00:00',
            '2030-13-01T10:00:00+03:00', '2031-06-01T10:00:00+25:00', '2031-06-01T10:00:00+03:60',
        ];

        // A new placement goes to another group: in this one the server already has an active placement.
        $popular = $this->createGroup($this->gameId, 'popular');

        $deprecations = $this->looseDateParseDeprecations(function () use ($id, $dates, $terms, $popular): void {
            foreach ([['POST', '/api/v1/admin/placements', $popular], ['PUT', '/api/v1/admin/placements/'.$id, $this->groupId]] as [$method, $uri, $groupId]) {
                foreach (['starts_at', 'expires_at'] as $field) {
                    foreach ($dates as $date) {
                        $this->admin($method, $uri, $this->placementBody($this->serverId, $groupId, [$field => $date] + $terms));
                        self::assertResponseStatusCodeSame(422, $method.' '.$field.' '.$date);
                        self::assertSame('validation_failed', $this->errorCode());
                        self::assertSame([$field], $this->violationFields());
                    }
                }
            }
        });

        self::assertSame([], $deprecations);
        $this->admin('GET', '/api/v1/admin/placements?server_id='.$this->serverId);
        self::assertSame([$id], array_column($this->data(), 'id'), 'Rejected requests create nothing.');
        self::assertSame('2030-12-01T07:00:00+00:00', $this->first()['starts_at'], 'Rejected dates change nothing.');
        self::assertSame('2031-12-01T07:00:00+00:00', $this->first()['expires_at'], 'Rejected dates change nothing.');
    }

    /**
     * T-151: a rejected date is reported as a date problem in the request language, not as a type of the value.
     * An empty required date keeps the type text: the administration form shows its own hint for it.
     */
    public function testRejectedTermDateMessageNamesTheDate(): void
    {
        $terms = ['starts_at' => '2030-12-01T07:00:00+00:00', 'expires_at' => '2031-12-01T07:00:00+00:00'];
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, $terms));
        self::assertResponseStatusCodeSame(201);
        $id = $this->intAt($this->data(), 'id');
        $popular = $this->createGroup($this->gameId, 'popular');
        $messages = [
            'ru' => 'Укажите существующую дату и время в формате ISO 8601.',
            'en' => 'Enter an existing date and time in ISO 8601 format.',
        ];
        $dates = [
            '2031-02-31T07:00:00+00:00', '2031-06-01T10:00:00+25:00', '2031-06-01T10:00:00+03:60', '2031-06-01T10:00:00+03:00:00',
            'abc', '2026-13-01',
        ];

        foreach ([['POST', '/api/v1/admin/placements', $popular], ['PUT', '/api/v1/admin/placements/'.$id, $this->groupId]] as [$method, $uri, $groupId]) {
            foreach (['starts_at', 'expires_at'] as $field) {
                foreach ($messages as $language => $message) {
                    foreach ($dates as $date) {
                        $body = $this->placementBody($this->serverId, $groupId, [$field => $date] + $terms);
                        $this->request($method, $uri, $body, $this->adminToken, ['Accept-Language' => $language]);
                        self::assertResponseStatusCodeSame(422, $method.' '.$field.' '.$date);
                        self::assertSame('validation_failed', $this->errorCode());
                        self::assertSame([[$field, $message]], $this->violationMessages(), $method.' '.$language.' '.$date);
                    }
                }

                foreach ([null, '', ' ', 20310601] as $value) {
                    $this->request($method, $uri, $this->placementBody($this->serverId, $groupId, [$field => $value] + $terms), $this->adminToken, ['Accept-Language' => 'ru']);
                    self::assertResponseStatusCodeSame(422, $method.' '.$field.' '.var_export($value, true));
                    self::assertSame('validation_failed', $this->errorCode());
                    [[$typeField, $typeMessage]] = $this->violationMessages();
                    self::assertSame($field, $typeField);
                    self::assertStringStartsWith('Тип значения должен быть ', $typeMessage, 'The form replaces this text with its own hint.');
                }
            }
        }
    }

    /**
     * T-149: dates that exist are accepted as before, including a leap day and a time zone offset.
     */
    public function testAcceptsExistingTermDatesAsBefore(): void
    {
        $this->admin('POST', '/api/v1/admin/placements', $this->placementBody($this->serverId, $this->groupId, [
            'starts_at' => '2028-02-29T10:00:00+03:00',
            'expires_at' => '2032-02-29T07:00:00.000Z',
        ]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame('2028-02-29T10:00:00+03:00', $this->data()['starts_at']);
        self::assertSame('2032-02-29T07:00:00+00:00', $this->data()['expires_at']);
        $id = $this->intAt($this->data(), 'id');

        $this->admin('PUT', '/api/v1/admin/placements/'.$id, $this->placementBody($this->serverId, $this->groupId, [
            'starts_at' => '2030-12-31T23:59:59',
            'expires_at' => '2031-01-31T10:00:00+03:00',
        ]));
        self::assertResponseIsSuccessful();
        self::assertSame('2030-12-31T23:59:59+00:00', $this->data()['starts_at']);
        self::assertSame('2031-01-31T10:00:00+03:00', $this->data()['expires_at']);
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
