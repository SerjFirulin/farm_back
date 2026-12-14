<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerProfile;
use App\Catalog\Domain\PlacementRepository;
use App\Catalog\Domain\ServerGroupRepository;
use App\Catalog\Domain\ServerRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Changes the opening date and time and, optionally, the description of existing season cards (T-140, "app:season-card:update").
 *
 * The card is the only server placed in a "cards" group of the game. The name, the link, the VIP mark, the likes, the logo,
 * the activity and the placement are never changed. A card that already has the data is not written, so a repeated run keeps
 * its updated_at. Any error leaves every card as it is; all cards of the file are written in one transaction.
 */
final readonly class SeasonCardUpdate
{
    public function __construct(
        private GameRepository $games,
        private ServerGroupRepository $groups,
        private PlacementRepository $placements,
        private ServerRepository $servers,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<SeasonCardChange> $changes
     * @param bool                   $dryRun  report what would be done and write nothing
     */
    public function run(array $changes, bool $dryRun): SeasonCardUpdateReport
    {
        $now = $this->clock->now();
        $plans = [];
        $errors = [];

        foreach ($changes as $index => $change) {
            $plan = $this->plan($change, $now);

            if (\is_string($plan)) {
                $errors[] = \sprintf('Card %d (%s, %s): %s.', $index + 1, $change->gameSlug, $change->groupCode, $plan);

                continue;
            }

            $plans[] = $plan;
        }

        if ([] !== $errors) {
            return new SeasonCardUpdateReport([], $errors);
        }

        $toWrite = array_values(array_filter($plans, static fn (array $plan): bool => SeasonCardOutcome::Updated === $plan['result']->outcome));

        if (!$dryRun && [] !== $toWrite) {
            $this->transactions->transactional(function () use ($toWrite, $now): void {
                foreach ($toWrite as $plan) {
                    $this->write($plan['server'], $plan['change'], $plan['result']->after, $now);
                }
            });

            $this->cache->invalidateTags(array_values(array_unique(array_map(
                static fn (array $plan): string => CatalogCacheTags::game($plan['server']->game()->id()),
                $toWrite,
            ))));
        }

        return new SeasonCardUpdateReport(array_map(static fn (array $plan): SeasonCardResult => $plan['result'], $plans), []);
    }

    /**
     * @return array{change: SeasonCardChange, server: Server, result: SeasonCardResult}|string the plan of the card or the reason it cannot be changed
     */
    private function plan(SeasonCardChange $change, \DateTimeImmutable $now): array|string
    {
        $game = $this->games->findBySlug($change->gameSlug);
        if (null === $game) {
            return \sprintf('game "%s" is not in the catalog', $change->gameSlug);
        }

        $group = $this->group($game, $change->groupCode);
        if (null === $group) {
            return \sprintf('the game has no group "%s"', $change->groupCode);
        }

        if (ServerGroupDisplayMode::Cards !== $group->displayMode()) {
            return \sprintf('group "%s" is shown as "%s", not as "cards"', $change->groupCode, $group->displayMode()->value);
        }

        $placements = $this->placements->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), null, $group->id(), null)->items;
        $servers = [];
        foreach ($placements as $placement) {
            $servers[$placement->server()->id()] = $placement->server();
        }

        if (1 !== \count($servers)) {
            return \sprintf('group "%s" must have exactly one card (a server with a placement), it has %d', $change->groupCode, \count($servers));
        }

        $server = array_values($servers)[0];
        $before = new SeasonCardState($server->openingDate()?->format('Y-m-d'), $server->openingTime()?->format('H:i'), $server->description());
        $after = new SeasonCardState($change->openingDate, $change->openingTime, $change->description ?? $server->description());

        return [
            'change' => $change,
            'server' => $server,
            'result' => new SeasonCardResult(
                $game->slug(),
                $group->code(),
                $server->id(),
                $before->equals($after) ? SeasonCardOutcome::Unchanged : SeasonCardOutcome::Updated,
                $before,
                $after,
                $this->warnings($game, $group, $server, $placements, $now),
            ),
        ];
    }

    private function group(Game $game, string $code): ?ServerGroup
    {
        foreach ($this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $group) {
            if ($code === $group->code()) {
                return $group;
            }
        }

        return null;
    }

    /**
     * The same conditions as the public catalog: an active game, group and server and a current active placement.
     *
     * @param list<Placement> $placements
     *
     * @return list<SeasonCardWarning>
     */
    private function warnings(Game $game, ServerGroup $group, Server $server, array $placements, \DateTimeImmutable $now): array
    {
        $warnings = [];

        $current = array_filter($placements, static fn (Placement $placement): bool => PlacementStatus::Active === $placement->status()
            && $placement->terms()->startsAt <= $now
            && $placement->terms()->expiresAt > $now);

        if ([] === $current) {
            $warnings[] = SeasonCardWarning::PlacementNotCurrent;
        }

        if (!$group->isActive()) {
            $warnings[] = SeasonCardWarning::GroupInactive;
        }

        if (!$server->isActive()) {
            $warnings[] = SeasonCardWarning::CardInactive;
        }

        if (!$game->isActive()) {
            $warnings[] = SeasonCardWarning::GameInactive;
        }

        return $warnings;
    }

    private function write(Server $server, SeasonCardChange $change, SeasonCardState $after, \DateTimeImmutable $now): void
    {
        $profile = new ServerProfile(
            $server->name(),
            $server->url(),
            $after->description,
            $server->likesCount(),
            $server->online(),
            $server->maxOnline(),
            $this->moment('Y-m-d', $change->openingDate),
            $this->moment('H:i', $change->openingTime),
        );

        $server->update($server->template(), $profile, $server->attributes(), $server->isActive(), $now);
        $this->servers->save($server);
    }

    private function moment(string $format, string $value): \DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat('!'.$format, $value);

        if (false === $moment) {
            throw new \LogicException(\sprintf('SeasonCardChangesParser accepts only %s values.', $format));
        }

        return $moment;
    }
}
