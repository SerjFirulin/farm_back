<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Application\Admin\AttributeTemplateAdministration;
use App\Catalog\Application\Admin\AttributeTemplateData;
use App\Catalog\Application\Admin\GameAdministration;
use App\Catalog\Application\Admin\GameData;
use App\Catalog\Application\Admin\ServerGroupAdministration;
use App\Catalog\Application\Admin\ServerGroupData;
use App\Catalog\Domain\AttributeTemplateRepository;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Media\Application\FileStorage;
use App\Media\Application\MediaLibrary;
use App\Media\Application\UploadedImage;
use App\Media\Domain\Model\MediaFile;
use App\Seo\Application\Admin\SeoAdministration;
use App\Seo\Application\Admin\SeoFieldsData;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Creates the games of the data file with their logos, characteristic templates, catalog groups and SEO.
 *
 * Only missing parts are created: a game, logo, template, group or SEO entry that exists is never changed or deleted,
 * so the run can be repeated and edits made in the admin panel survive. Lineage 2 and Path of Exile are never touched.
 * The write is atomic; files uploaded before a failure are removed.
 */
final readonly class GamesImport
{
    public function __construct(
        private GamesDataLoader $loader,
        private GameRepository $games,
        private AttributeTemplateRepository $templates,
        private ServerGroupRepository $groups,
        private SeoEntryRepository $seoEntries,
        private GameAdministration $gameAdministration,
        private AttributeTemplateAdministration $templateAdministration,
        private ServerGroupAdministration $groupAdministration,
        private SeoAdministration $seoAdministration,
        private MediaLibrary $media,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws GamesDataException
     */
    public function run(string $dataFile, bool $execute): GamesImportReport
    {
        $specs = $this->loader->load($dataFile);
        $existing = $this->existingGames();

        $changes = [];
        $unchanged = [];
        foreach ($specs as $spec) {
            $missing = $this->missing($spec, $existing[$spec->slug] ?? null);
            if ([] === $missing) {
                $unchanged[] = $spec->slug;
            } else {
                $changes[$spec->slug] = $missing;
            }
        }

        if ($execute && [] !== $changes) {
            $uploaded = [];
            try {
                $this->transactions->transactional(function () use ($specs, $existing, $changes, &$uploaded): void {
                    foreach ($specs as $spec) {
                        if (isset($changes[$spec->slug])) {
                            $this->create($spec, $existing[$spec->slug] ?? null, $uploaded);
                        }
                    }
                });
            } catch (\Throwable $e) {
                foreach ($uploaded as $file) {
                    $this->storage->delete($file->path());
                }

                throw $e;
            }
        }

        return new GamesImportReport($execute, $this->clock->now(), $changes, $unchanged);
    }

    /**
     * @return array<string, Game>
     */
    private function existingGames(): array
    {
        $games = [];
        foreach ($this->games->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), null)->items as $game) {
            $games[$game->slug()] = $game;
        }

        return $games;
    }

    /**
     * @return list<string>
     */
    private function missing(GameSpec $spec, ?Game $game): array
    {
        $missing = [];
        if (null === $game) {
            return [GamesImportReport::GAME, GamesImportReport::LOGO, GamesImportReport::TEMPLATE, ...array_map(static fn (GroupSpec $g): string => GamesImportReport::GROUP.':'.$g->code, $spec->groups), GamesImportReport::SEO];
        }

        if (null === $game->logo()) {
            $missing[] = GamesImportReport::LOGO;
        }
        if ([] === $this->templates->paginate(new PageRequest(1, 1), $game->id())->items) {
            $missing[] = GamesImportReport::TEMPLATE;
        }
        $codes = array_map(static fn ($group): string => $group->code(), $this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items);
        foreach ($spec->groups as $group) {
            if (!\in_array($group->code, $codes, true)) {
                $missing[] = GamesImportReport::GROUP.':'.$group->code;
            }
        }
        if (null === $this->seoEntries->findByPageKey(SeoEntry::key(SeoPageType::Game, $game, null))) {
            $missing[] = GamesImportReport::SEO;
        }

        return $missing;
    }

    /**
     * @param list<MediaFile> $uploaded files stored by this run
     */
    private function create(GameSpec $spec, ?Game $existing, array &$uploaded): void
    {
        if (null === $existing) {
            $game = $this->gameAdministration->create(new GameData($spec->slug, $spec->name, $spec->position, true, $this->uploadLogo($spec, $uploaded)->id()));
        } else {
            $game = $existing;
            if (null === $game->logo()) {
                $this->gameAdministration->update($game->id(), new GameData($game->slug(), $game->name(), $game->position(), $game->isActive(), $this->uploadLogo($spec, $uploaded)->id()));
            }
        }

        if ([] === $this->templates->paginate(new PageRequest(1, 1), $game->id())->items) {
            $this->templateAdministration->create($game->id(), new AttributeTemplateData($spec->templateName, null, $spec->fields));
        }

        $codes = array_map(static fn ($group): string => $group->code(), $this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items);
        foreach ($spec->groups as $group) {
            if (!\in_array($group->code, $codes, true)) {
                $this->groupAdministration->create($game->id(), new ServerGroupData($group->code, $group->title, $group->position, true, $group->serversLimit, $group->sortMode, ServerGroupDisplayMode::List));
            }
        }

        if (null === $this->seoEntries->findByPageKey(SeoEntry::key(SeoPageType::Game, $game, null))) {
            $this->seoAdministration->save(SeoPageType::Game, $game->id(), null, new SeoFieldsData($spec->metaTitle, $spec->metaDescription, $spec->metaKeywords, null, null, null, null, null, null, null, null));
        }
    }

    /**
     * @param list<MediaFile> $uploaded
     */
    private function uploadLogo(GameSpec $spec, array &$uploaded): MediaFile
    {
        $file = $this->media->upload(new UploadedImage($spec->logoFile, 'image/png'));
        $uploaded[] = $file;

        return $file;
    }
}
