<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class ServerGroupTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-01 10:00:00');
    }

    public function testCreatesGroupWithGivenSettings(): void
    {
        $group = $this->group('popular', 2, true, 10);

        self::assertSame('popular', $group->code());
        self::assertSame(2, $group->position());
        self::assertTrue($group->isActive());
        self::assertSame(10, $group->serversLimit());
        self::assertSame(ServerGroupSortMode::LikesCountDesc, $group->sortMode());
        self::assertSame(ServerGroupDisplayMode::Cards, $group->displayMode());
        self::assertEquals($this->now, $group->createdAt());
        self::assertEquals($this->now, $group->updatedAt());
    }

    public function testLimitMayBeAbsentAndPositionMayBeZero(): void
    {
        $group = $this->group('upcoming', 0, false, null);

        self::assertNull($group->serversLimit());
        self::assertSame(0, $group->position());
        self::assertFalse($group->isActive());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'starts with digit' => ['1top'];
        yield 'uppercase' => ['Top'];
        yield 'dash' => ['top-servers'];
        yield 'space' => ['top servers'];
        yield 'cyrillic' => ['топ'];
        yield 'too long' => [str_repeat('a', 65)];
    }

    public function testRejectsInvalidCode(): void
    {
        foreach (self::invalidCodes() as $case => $arguments) {
            try {
                $this->checkRejectsInvalidCode(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsInvalidCode(string $code): void
    {
        $this->assertViolation('invalid_group_code', fn () => $this->group($code));
    }

    public function testAcceptsCodeOfMaximumLength(): void
    {
        self::assertSame(str_repeat('a', 64), $this->group(str_repeat('a', 64))->code());
    }

    public function testRejectsNegativePosition(): void
    {
        $this->assertViolation('invalid_position', fn () => $this->group('top', -1));
    }

    public function testRejectsLimitBelowOne(): void
    {
        foreach (self::invalidLimits() as $case => $arguments) {
            try {
                $this->checkRejectsLimitBelowOne(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsLimitBelowOne(int $limit): void
    {
        $this->assertViolation('invalid_servers_limit', fn () => $this->group('top', 1, true, $limit));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    public function testUpdateAppliesSameRulesAndKeepsStateOnFailure(): void
    {
        $group = $this->group('top', 1, true, 5);
        $later = $this->now->modify('+1 day');

        $group->update('best', new LocalizedText(['ru' => 'Лучшие']), 3, false, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $later);

        self::assertSame('best', $group->code());
        self::assertSame(3, $group->position());
        self::assertFalse($group->isActive());
        self::assertNull($group->serversLimit());
        self::assertSame(ServerGroupDisplayMode::List, $group->displayMode());
        self::assertEquals($this->now, $group->createdAt());
        self::assertEquals($later, $group->updatedAt());

        $this->assertViolation('invalid_group_code', fn () => $group->update('Bad Code', new LocalizedText(['ru' => 'X']), 1, true, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $later->modify('+1 day')));

        self::assertSame('best', $group->code());
        self::assertEquals($later, $group->updatedAt());
    }

    public function testIdIsUnavailableBeforePersisting(): void
    {
        $this->expectException(\LogicException::class);

        $this->group('top')->id();
    }

    public function testModeEnumsListTheirValues(): void
    {
        self::assertSame(['created_at', 'opening_date_asc', 'opening_date_desc', 'likes_count_desc'], ServerGroupSortMode::values());
        self::assertSame(['list', 'cards'], ServerGroupDisplayMode::values());
    }

    private function group(string $code, int $position = 1, bool $active = true, ?int $limit = null): ServerGroup
    {
        $game = new Game('lineage-2', new LocalizedText(['ru' => 'Lineage 2']), 1, true, $this->now);

        return new ServerGroup($game, $code, new LocalizedText(['ru' => 'Группа']), $position, $active, $limit, ServerGroupSortMode::LikesCountDesc, ServerGroupDisplayMode::Cards, $this->now);
    }

    private function assertViolation(string $code, callable $action): void
    {
        try {
            $action();
        } catch (DomainRuleViolation $violation) {
            self::assertSame($code, $violation->errorCode);

            return;
        }

        self::fail('Expected a violation with code '.$code);
    }
}
