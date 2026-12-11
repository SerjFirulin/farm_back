<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class GameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validSlugs(): iterable
    {
        yield 'word' => ['lineage'];
        yield 'with digit' => ['lineage-2'];
        yield 'digits only' => ['2'];
        yield 'several parts' => ['path-of-exile-2'];
    }

    public function testAcceptsSlug(): void
    {
        foreach (self::validSlugs() as $case => $arguments) {
            try {
                $this->checkAcceptsSlug(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkAcceptsSlug(string $slug): void
    {
        self::assertSame($slug, $this->game($slug)->slug());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSlugs(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Lineage'];
        yield 'space' => ['lineage 2'];
        yield 'underscore' => ['lineage_2'];
        yield 'double hyphen' => ['lineage--2'];
        yield 'leading hyphen' => ['-lineage'];
        yield 'trailing hyphen' => ['lineage-'];
        yield 'slash' => ['lineage/2'];
        yield 'dot segments' => ['..'];
        yield 'cyrillic' => ['линейка'];
    }

    public function testRejectsSlug(): void
    {
        foreach (self::invalidSlugs() as $case => $arguments) {
            try {
                $this->checkRejectsSlug(...$arguments);
            } catch (AssertionFailedError $failure) {
                self::fail('Case "'.$case.'": '.$failure->getMessage());
            }
        }
    }

    private function checkRejectsSlug(string $slug): void
    {
        try {
            $this->game($slug);
        } catch (DomainRuleViolation) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('Slug "'.$slug.'" must be rejected.');
    }

    public function testRejectsNegativePositionOnCreateAndUpdate(): void
    {
        try {
            $this->game('lineage-2', -1);
            self::fail('Expected a violation.');
        } catch (DomainRuleViolation $violation) {
            self::assertSame('invalid_position', $violation->errorCode);
        }

        $game = $this->game('lineage-2');

        $this->expectException(DomainRuleViolation::class);

        $game->update('lineage-2', new LocalizedText(['ru' => 'L2']), -1, true, new \DateTimeImmutable());
    }

    public function testUpdateChangesFieldsAndTouchesUpdatedAt(): void
    {
        $created = new \DateTimeImmutable('2026-01-01 10:00:00');
        $game = new Game('lineage-2', new LocalizedText(['ru' => 'L2']), 1, true, $created);
        $later = $created->modify('+1 hour');

        $game->update('lineage-3', new LocalizedText(['ru' => 'L3', 'en' => 'L3 en']), 4, false, $later);

        self::assertSame('lineage-3', $game->slug());
        self::assertSame(['ru' => 'L3', 'en' => 'L3 en'], $game->name()->toArray());
        self::assertSame(4, $game->position());
        self::assertFalse($game->isActive());
        self::assertEquals($created, $game->createdAt());
        self::assertEquals($later, $game->updatedAt());
    }

    public function testFailedUpdateKeepsPreviousValues(): void
    {
        $game = $this->game('lineage-2');

        try {
            $game->update('Bad Slug', new LocalizedText(['ru' => 'Other']), 9, false, new \DateTimeImmutable());
        } catch (DomainRuleViolation) {
        }

        self::assertSame('lineage-2', $game->slug());
        self::assertSame(1, $game->position());
        self::assertTrue($game->isActive());
    }

    public function testLogoIsAbsentByDefaultAndIdNeedsPersisting(): void
    {
        $game = $this->game('lineage-2');

        self::assertNull($game->logo());

        $this->expectException(\LogicException::class);
        $game->id();
    }

    private function game(string $slug, int $position = 1): Game
    {
        return new Game($slug, new LocalizedText(['ru' => 'Lineage 2']), $position, true, new \DateTimeImmutable());
    }
}
