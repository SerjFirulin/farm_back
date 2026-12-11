<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog;

use App\Catalog\Domain\Attribute\ServerAttributes;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\Model\ServerProfile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;
use PHPUnit\Framework\TestCase;

final class PlacementTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-09 12:00:00');
    }

    public function testPremiumRequiresPositiveAndStandardForbidsPosition(): void
    {
        $this->assertViolation('premium_position_required', fn (): PlacementTerms => $this->terms(PlacementType::Premium, 0));
        $this->assertViolation('standard_position_not_allowed', fn (): PlacementTerms => $this->terms(PlacementType::Standard, 1));
        $this->assertViolation('invalid_placement_term', fn (): PlacementTerms => $this->terms(PlacementType::Standard, null, '+1 day', '+1 day'));
    }

    public function testExpiresExactlyAtExpirationTime(): void
    {
        $game = $this->game();
        $placement = new Placement($this->server($game), $this->group($game), $this->terms(), $this->now);
        $placement->disable($this->now);

        $this->assertViolation('placement_expired', fn () => $placement->enable($this->now->modify('+30 days')));

        $placement->enable($this->now->modify('+30 days -1 second'));
        self::assertSame(PlacementStatus::Active, $placement->status());
    }

    public function testDisabledPlacementMayGetEndedTerm(): void
    {
        $game = $this->game();
        $placement = new Placement($this->server($game), $this->group($game), $this->terms(), $this->now);

        $this->assertViolation('placement_expired', fn () => $placement->changeTerms($this->terms(PlacementType::Standard, null, '-10 days', '-1 day'), $this->now));

        $placement->disable($this->now);
        $placement->changeTerms($this->terms(PlacementType::Standard, null, '-10 days', '-1 day'), $this->now);
        self::assertSame(PlacementStatus::Disabled, $placement->status());
    }

    public function testGroupOfAnotherGameIsRejected(): void
    {
        $this->assertViolation(
            'group_game_mismatch',
            fn (): Placement => new Placement($this->server($this->game()), $this->group($this->game()), $this->terms(), $this->now),
        );
    }

    private function assertViolation(string $code, \Closure $action): void
    {
        try {
            $action();
            self::fail(\sprintf('Expected "%s" violation.', $code));
        } catch (DomainRuleViolation $exception) {
            self::assertSame($code, $exception->errorCode);
        }
    }

    private function terms(PlacementType $type = PlacementType::Standard, ?int $position = null, string $starts = '-1 day', string $expires = '+30 days'): PlacementTerms
    {
        return new PlacementTerms($type, $position, $this->now->modify($starts), $this->now->modify($expires));
    }

    private function game(): Game
    {
        return new Game('lineage-2', new LocalizedText(['ru' => 'Lineage 2']), 0, true, $this->now);
    }

    private function server(Game $game): Server
    {
        return new Server($game, null, new ServerProfile('Scryde', 'https://example.com', null, 0, 0, null, null, null), ServerAttributes::empty(), true, $this->now);
    }

    private function group(Game $game): ServerGroup
    {
        return new ServerGroup($game, 'upcoming', new LocalizedText(['ru' => 'Скоро']), 0, true, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $this->now);
    }
}
