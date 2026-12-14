<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

use App\Catalog\Application\Admin\PlacementAdministration;
use App\Catalog\Application\Admin\ServerAdministration;
use App\Catalog\Application\Admin\ServerData;
use App\Catalog\Application\Admin\ServerGroupAdministration;
use App\Catalog\Application\Admin\ServerGroupData;
use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Creates the card of the current season for the games of the data file, set up as the league card of Path of Exile 2:
 * a "cards" group with the limit 1, one server without a template and a standard placement in the group.
 *
 * The group code is the key of the run: a game that already has the group is skipped as a whole, so a repeated run adds
 * nothing and the card, the group and the placement edited in the admin panel stay as they are. A group with
 * placements cannot be deleted, so the card is never created twice. All games are written in one transaction.
 */
final readonly class SeasonCardsImport
{
    public const int MAX_PLACEMENT_DAYS = 3650;

    private const int GROUP_POSITION = 1;
    private const int GROUP_SERVERS_LIMIT = 1;

    public function __construct(
        private SeasonCardsDataLoader $loader,
        private GameRepository $games,
        private ServerGroupRepository $groups,
        private ServerGroupAdministration $groupAdministration,
        private ServerAdministration $serverAdministration,
        private PlacementAdministration $placementAdministration,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int $placementDays term of the placement, counted from the run time
     *
     * @throws SeasonCardsDataException
     */
    public function run(string $dataFile, bool $execute, int $placementDays): SeasonCardsImportReport
    {
        if ($placementDays < 1 || $placementDays > self::MAX_PLACEMENT_DAYS) {
            throw new \InvalidArgumentException(\sprintf('Placement term must be 1-%d days.', self::MAX_PLACEMENT_DAYS));
        }

        $specs = $this->loader->load($dataFile);
        $games = $this->games();
        $now = $this->clock->now();
        $expiresAt = $now->modify(\sprintf('+%d days', $placementDays));

        $toCreate = [];
        $unchanged = [];
        foreach ($specs as $spec) {
            $game = $games[$spec->gameSlug] ?? throw new SeasonCardsDataException(\sprintf('Game "%s" does not exist in the catalog: run app:import:games --execute first.', $spec->gameSlug));
            if ($this->hasGroup($game, $spec->groupCode)) {
                $unchanged[] = $spec->gameSlug;
            } else {
                $toCreate[] = [$spec, $game];
            }
        }

        if ($execute && [] !== $toCreate) {
            $terms = new PlacementTerms(PlacementType::Standard, null, $now, $expiresAt);
            $this->transactions->transactional(function () use ($toCreate, $terms): void {
                foreach ($toCreate as [$spec, $game]) {
                    $this->create($spec, $game, $terms);
                }
            });

            $this->cache->invalidateTags(array_map(static fn (array $item): string => CatalogCacheTags::game($item[1]->id()), $toCreate));
        }

        return new SeasonCardsImportReport(
            $execute,
            $now,
            $expiresAt,
            array_map(static fn (array $item): string => $item[0]->gameSlug, $toCreate),
            $unchanged,
        );
    }

    private function create(SeasonCardSpec $spec, Game $game, PlacementTerms $terms): void
    {
        $group = $this->groupAdministration->create($game->id(), new ServerGroupData(
            $spec->groupCode,
            $spec->groupTitle,
            self::GROUP_POSITION,
            true,
            self::GROUP_SERVERS_LIMIT,
            ServerGroupSortMode::CreatedAt,
            ServerGroupDisplayMode::Cards,
        ));

        $server = $this->serverAdministration->create($game->id(), new ServerData(null, $spec->server, [], [], true, null));

        $this->placementAdministration->create($server->id(), $group->id(), $terms);
    }

    /**
     * @return array<string, Game>
     */
    private function games(): array
    {
        $games = [];
        foreach ($this->games->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), null)->items as $game) {
            $games[$game->slug()] = $game;
        }

        return $games;
    }

    private function hasGroup(Game $game, string $code): bool
    {
        foreach ($this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $group) {
            if ($code === $group->code()) {
                return true;
            }
        }

        return false;
    }
}
