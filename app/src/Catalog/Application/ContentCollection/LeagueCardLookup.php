<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\PlacementRepository;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Finds the league or season card of a game (T-166, document analyst, 4.1; CONTENT-RULES 3.4): the only server placed
 * in the card group of the game, the group shown as cards. Only reads.
 */
final readonly class LeagueCardLookup
{
    /** Game => code of its card group. Other games have no card. */
    public const array GROUPS = [
        'poe2' => 'poe2_new_league',
        'diablo-4' => 'diablo_4_season',
        'last-epoch' => 'last_epoch_season',
    ];

    public function __construct(
        private GameRepository $games,
        private ServerGroupRepository $groups,
        private PlacementRepository $placements,
        private ClockInterface $clock,
    ) {
    }

    public static function hasCard(string $gameSlug): bool
    {
        return \array_key_exists($gameSlug, self::GROUPS);
    }

    /**
     * The card, or null when the game has no card group or the group is not exactly one card.
     */
    public function find(string $gameSlug): ?LeagueCard
    {
        $code = self::GROUPS[$gameSlug] ?? null;
        $game = null === $code ? null : $this->games->findBySlug($gameSlug);

        if (null === $code || null === $game) {
            return null;
        }

        $group = null;

        foreach ($this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $candidate) {
            if ($code === $candidate->code()) {
                $group = $candidate;

                break;
            }
        }

        if (null === $group || ServerGroupDisplayMode::Cards !== $group->displayMode()) {
            return null;
        }

        $servers = [];
        $now = $this->clock->now();
        $placed = false;

        foreach ($this->placements->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), null, $group->id(), null)->items as $placement) {
            $servers[$placement->server()->id()] = $placement->server();
            $placed = $placed || self::isCurrent($placement, $now);
        }

        if (1 !== \count($servers)) {
            return null;
        }

        $server = array_values($servers)[0];

        return new LeagueCard(
            $server->id(),
            $game->id(),
            $gameSlug,
            $server->openingDate()?->format('Y-m-d'),
            $server->openingTime()?->format('H:i'),
            $server->description(),
            $server->isActive() && $group->isActive(),
            $placed,
        );
    }

    /**
     * The same condition as the public catalog (and app:season-card:update): an active placement within its terms.
     */
    private static function isCurrent(Placement $placement, \DateTimeImmutable $now): bool
    {
        return PlacementStatus::Active === $placement->status()
            && $placement->terms()->startsAt <= $now
            && $placement->terms()->expiresAt > $now;
    }
}
