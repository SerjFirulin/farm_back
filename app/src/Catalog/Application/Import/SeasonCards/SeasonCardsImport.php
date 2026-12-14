<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

use App\Catalog\Application\Admin\PlacementAdministration;
use App\Catalog\Application\Admin\ServerAdministration;
use App\Catalog\Application\Admin\ServerData;
use App\Catalog\Application\Admin\ServerGroupAdministration;
use App\Catalog\Application\Admin\ServerGroupData;
use App\Catalog\Application\Import\LogoSpec;
use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\PlacementRepository;
use App\Catalog\Domain\ServerGroupRepository;
use App\Media\Application\FileStorage;
use App\Media\Application\MediaLibrary;
use App\Media\Application\UploadedImage;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Creates the card of the current season for the games of the data file, set up as the league card of Path of Exile 2:
 * a "cards" group with the limit 1, one server without a template, with the picture of the data file as its logo, and a
 * standard placement in the group.
 *
 * The group code is the key of the run: a game that already has the group is skipped as a whole, so a repeated run adds
 * nothing and the card, the group and the placement edited in the admin panel stay as they are. A group with
 * placements cannot be deleted, so the card is never created twice.
 *
 * With $updateImage the card of an existing group (the only server with an active placement in it) gets the picture of
 * the data file as its logo when its logo differs; nothing else of the card, the group or the placement is changed.
 * All games are written in one transaction; files uploaded before a failure are removed.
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
        private PlacementRepository $placements,
        private ServerGroupAdministration $groupAdministration,
        private ServerAdministration $serverAdministration,
        private PlacementAdministration $placementAdministration,
        private MediaLibrary $media,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int  $placementDays term of the placement, counted from the run time
     * @param bool $updateImage   set the picture of the data file to the cards of existing groups
     *
     * @throws SeasonCardsDataException
     */
    public function run(string $dataFile, bool $execute, int $placementDays, bool $updateImage = false): SeasonCardsImportReport
    {
        if ($placementDays < 1 || $placementDays > self::MAX_PLACEMENT_DAYS) {
            throw new \InvalidArgumentException(\sprintf('Placement term must be 1-%d days.', self::MAX_PLACEMENT_DAYS));
        }

        $specs = $this->loader->load($dataFile);
        $games = $this->games();
        $now = $this->clock->now();
        $expiresAt = $now->modify(\sprintf('+%d days', $placementDays));

        $toCreate = [];
        $toUpdate = [];
        $unchanged = [];
        $withoutCard = [];
        foreach ($specs as $spec) {
            $game = $games[$spec->gameSlug] ?? throw new SeasonCardsDataException(\sprintf('Game "%s" does not exist in the catalog: run app:import:games --execute first.', $spec->gameSlug));
            $group = $this->group($game, $spec->groupCode);
            if (null === $group) {
                $toCreate[] = [$spec, $game];

                continue;
            }

            if (!$updateImage || null === $spec->logo) {
                $unchanged[] = $spec->gameSlug;

                continue;
            }

            $card = $this->card($group);
            if (null === $card) {
                $withoutCard[] = $spec->gameSlug;
            } elseif (self::sameLogo($spec->logo, $card->logo())) {
                $unchanged[] = $spec->gameSlug;
            } else {
                $toUpdate[] = [$spec, $card, $spec->logo];
            }
        }

        if ($execute && ([] !== $toCreate || [] !== $toUpdate)) {
            $this->write($toCreate, $toUpdate, new PlacementTerms(PlacementType::Standard, null, $now, $expiresAt));

            $gameIds = [
                ...array_map(static fn (array $item): int => $item[1]->id(), $toCreate),
                ...array_map(static fn (array $item): int => $item[1]->game()->id(), $toUpdate),
            ];
            $this->cache->invalidateTags(array_map(CatalogCacheTags::game(...), $gameIds));
        }

        return new SeasonCardsImportReport(
            $execute,
            $now,
            $expiresAt,
            array_map(static fn (array $item): string => $item[0]->gameSlug, $toCreate),
            array_map(static fn (array $item): string => $item[0]->gameSlug, $toUpdate),
            $unchanged,
            $withoutCard,
        );
    }

    /**
     * @param list<array{SeasonCardSpec, Game}>             $toCreate
     * @param list<array{SeasonCardSpec, Server, LogoSpec}> $toUpdate
     */
    private function write(array $toCreate, array $toUpdate, PlacementTerms $terms): void
    {
        $uploaded = [];
        try {
            $this->transactions->transactional(function () use ($toCreate, $toUpdate, $terms, &$uploaded): void {
                foreach ($toCreate as [$spec, $game]) {
                    $logo = null === $spec->logo ? null : $this->upload($spec->logo, $uploaded);
                    $this->create($spec, $game, $logo, $terms);
                }
                foreach ($toUpdate as [, $card, $logo]) {
                    $this->serverAdministration->changeLogo($card->id(), $this->upload($logo, $uploaded)->id());
                }
            });
        } catch (\Throwable $e) {
            foreach ($uploaded as $file) {
                $this->storage->delete($file->path());
            }

            throw $e;
        }
    }

    private function create(SeasonCardSpec $spec, Game $game, ?MediaFile $logo, PlacementTerms $terms): void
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

        $server = $this->serverAdministration->create($game->id(), new ServerData(null, $spec->server, [], [], true, $logo?->id()));

        $this->placementAdministration->create($server->id(), $group->id(), $terms);
    }

    /**
     * @param list<MediaFile> $uploaded files stored by this run
     */
    private function upload(LogoSpec $logo, array &$uploaded): MediaFile
    {
        $file = $this->media->upload(new UploadedImage($logo->path, $logo->mimeType));
        $uploaded[] = $file;

        return $file;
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
     * The card shown in the group: the only server with an active placement there. None or several servers is not a
     * card the import may change.
     */
    private function card(ServerGroup $group): ?Server
    {
        $servers = [];
        foreach ($this->placements->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), null, $group->id(), PlacementStatus::Active)->items as $placement) {
            $servers[$placement->server()->id()] = $placement->server();
        }

        return 1 === \count($servers) ? array_values($servers)[0] : null;
    }

    private static function sameLogo(LogoSpec $expected, ?MediaFile $actual): bool
    {
        return null !== $actual && $expected->matches($actual);
    }
}
