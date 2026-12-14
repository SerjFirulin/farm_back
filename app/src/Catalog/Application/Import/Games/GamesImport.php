<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Application\Admin\AttributeTemplateAdministration;
use App\Catalog\Application\Admin\AttributeTemplateData;
use App\Catalog\Application\Admin\GameAdministration;
use App\Catalog\Application\Admin\GameData;
use App\Catalog\Application\Admin\ServerGroupAdministration;
use App\Catalog\Application\Admin\ServerGroupData;
use App\Catalog\Application\Public\CatalogCacheTags;
use App\Catalog\Domain\AttributeTemplateRepository;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Cms\Application\Admin\CmsAdministration;
use App\Cms\Application\Admin\ContentBlockData;
use App\Cms\Application\CmsCacheTags;
use App\Cms\Application\Public\GameDescriptions;
use App\Cms\Domain\ContentBlockRepository;
use App\Media\Application\FileStorage;
use App\Media\Application\MediaLibrary;
use App\Media\Application\UploadedImage;
use App\Media\Domain\Model\MediaFile;
use App\Seo\Application\Admin\SeoAdministration;
use App\Seo\Application\Admin\SeoFieldsData;
use App\Seo\Application\SeoCacheTags;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Creates the games of the data file with their logos, characteristic templates, catalog groups, SEO and description.
 *
 * Only missing parts are created, so the run can be repeated and edits made in the admin panel survive. With $update the
 * logo, the SEO fields given in the data file and the description are overwritten when they differ. The game itself
 * (name, position, activity), templates, groups, servers and news are never changed. The write is atomic; files uploaded
 * before a failure are removed.
 */
final readonly class GamesImport
{
    public function __construct(
        private GamesDataLoader $loader,
        private GameRepository $games,
        private AttributeTemplateRepository $templates,
        private ServerGroupRepository $groups,
        private SeoEntryRepository $seoEntries,
        private ContentBlockRepository $blocks,
        private GameAdministration $gameAdministration,
        private AttributeTemplateAdministration $templateAdministration,
        private ServerGroupAdministration $groupAdministration,
        private SeoAdministration $seoAdministration,
        private CmsAdministration $cmsAdministration,
        private MediaLibrary $media,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws GamesDataException
     */
    public function run(string $dataFile, bool $execute, bool $update = false): GamesImportReport
    {
        $specs = $this->loader->load($dataFile);
        $existing = $this->existingGames();

        foreach ($specs as $spec) {
            if (!\array_key_exists($spec->slug, $existing)) {
                $this->checkNewGame($spec);
            }
        }

        $created = [];
        $updated = [];
        $unchanged = [];
        foreach ($specs as $spec) {
            $game = $existing[$spec->slug] ?? null;
            $missing = $this->missing($spec, $game);
            $changed = $update && null !== $game ? $this->changed($spec, $game) : [];

            if ([] !== $missing) {
                $created[$spec->slug] = $missing;
            }
            if ([] !== $changed) {
                $updated[$spec->slug] = $changed;
            }
            if ([] === $missing && [] === $changed) {
                $unchanged[] = $spec->slug;
            }
        }

        if ($execute && ([] !== $created || [] !== $updated)) {
            $uploaded = [];
            try {
                $this->transactions->transactional(function () use ($specs, $existing, $created, $updated, &$uploaded): void {
                    foreach ($specs as $spec) {
                        $this->apply($spec, $existing[$spec->slug] ?? null, $created[$spec->slug] ?? [], $updated[$spec->slug] ?? [], $uploaded);
                    }
                });
            } catch (\Throwable $e) {
                foreach ($uploaded as $file) {
                    $this->storage->delete($file->path());
                }

                throw $e;
            }

            $this->cache->invalidateTags([CatalogCacheTags::GAMES, SeoCacheTags::SEO, CmsCacheTags::CMS]);
        }

        return new GamesImportReport($execute, $this->clock->now(), $created, $updated, $unchanged);
    }

    /**
     * A game created by the import needs SEO; a "news" game without a template needs an H1 and a description too.
     */
    private function checkNewGame(GameSpec $spec): void
    {
        if (null === $spec->seo) {
            throw new GamesDataException(\sprintf('Game "%s" does not exist yet: "seo" is required to create it.', $spec->slug));
        }

        if (null === $spec->templateName && (null === $spec->seo->h1 || null === $spec->description)) {
            throw new GamesDataException(\sprintf('Game "%s" without a template does not exist yet: "seo.h1" and "description" are required to create it.', $spec->slug));
        }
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
     * @return list<string> parts to create
     */
    private function missing(GameSpec $spec, ?Game $game): array
    {
        $groups = array_map(static fn (GroupSpec $group): string => GamesImportReport::GROUP.':'.$group->code, $spec->groups);

        if (null === $game) {
            $parts = [GamesImportReport::GAME, GamesImportReport::LOGO];
            if (null !== $spec->templateName) {
                $parts[] = GamesImportReport::TEMPLATE;
            }
            $parts = [...$parts, ...$groups, GamesImportReport::SEO];
            if (null !== $spec->description) {
                $parts[] = GamesImportReport::DESCRIPTION;
            }

            return $parts;
        }

        $missing = [];
        if (null === $game->logo()) {
            $missing[] = GamesImportReport::LOGO;
        }
        if (null !== $spec->templateName && !$this->hasTemplate($game)) {
            $missing[] = GamesImportReport::TEMPLATE;
        }
        $codes = $this->groupCodes($game);
        foreach ($spec->groups as $index => $group) {
            if (!\in_array($group->code, $codes, true)) {
                $missing[] = $groups[$index];
            }
        }
        if (null !== $spec->seo && null === $this->seoEntry($game)) {
            $missing[] = GamesImportReport::SEO;
        }
        if (null !== $spec->description && null === $this->blocks->findByCode(GameDescriptions::blockCode($game->slug()))) {
            $missing[] = GamesImportReport::DESCRIPTION;
        }

        return $missing;
    }

    /**
     * @return list<string> existing parts that differ from the data file
     */
    private function changed(GameSpec $spec, Game $game): array
    {
        $changed = [];

        $logo = $game->logo();
        if (null !== $logo && !$spec->logo->matches($logo)) {
            $changed[] = GamesImportReport::LOGO;
        }

        $entry = $this->seoEntry($game);
        if (null !== $spec->seo && null !== $entry && self::seoDiffers($spec->seo, $entry->fields())) {
            $changed[] = GamesImportReport::SEO;
        }

        $block = $this->blocks->findByCode(GameDescriptions::blockCode($game->slug()));
        if (null !== $spec->description && null !== $block
            && (!self::same($spec->description->title, $block->title()) || !self::same($spec->description->content, $block->content()))) {
            $changed[] = GamesImportReport::DESCRIPTION;
        }

        return $changed;
    }

    /**
     * @param list<string>    $create
     * @param list<string>    $update
     * @param list<MediaFile> $uploaded files stored by this run
     */
    private function apply(GameSpec $spec, ?Game $game, array $create, array $update, array &$uploaded): void
    {
        $parts = [...$create, ...$update];
        if ([] === $parts) {
            return;
        }

        if (null === $game) {
            $game = $this->gameAdministration->create(new GameData($spec->slug, $spec->name, $spec->position, true, $this->uploadLogo($spec, $uploaded)->id()));
        } elseif (\in_array(GamesImportReport::LOGO, $parts, true)) {
            $this->gameAdministration->update($game->id(), new GameData($game->slug(), $game->name(), $game->position(), $game->isActive(), $this->uploadLogo($spec, $uploaded)->id()));
        }

        if (null !== $spec->templateName && \in_array(GamesImportReport::TEMPLATE, $create, true)) {
            $this->templateAdministration->create($game->id(), new AttributeTemplateData($spec->templateName, null, $spec->fields));
        }

        foreach ($spec->groups as $group) {
            if (\in_array(GamesImportReport::GROUP.':'.$group->code, $create, true)) {
                $this->groupAdministration->create($game->id(), new ServerGroupData($group->code, $group->title, $group->position, true, $group->serversLimit, $group->sortMode, ServerGroupDisplayMode::List));
            }
        }

        if (null !== $spec->seo && \in_array(GamesImportReport::SEO, $parts, true)) {
            $this->seoAdministration->save(SeoPageType::Game, $game->id(), null, self::seoData($spec->seo, $this->seoEntry($game)?->fields()));
        }

        if (null !== $spec->description && \in_array(GamesImportReport::DESCRIPTION, $parts, true)) {
            $this->saveDescription($spec->description, $game);
        }
    }

    private function saveDescription(GameDescriptionSpec $description, Game $game): void
    {
        $code = GameDescriptions::blockCode($game->slug());
        $block = $this->blocks->findByCode($code);

        if (null === $block) {
            $this->cmsAdministration->createBlock(new ContentBlockData($code, $description->title, $description->content, null, 0, true));

            return;
        }

        $this->cmsAdministration->updateBlock(
            $block->id(),
            new ContentBlockData($code, $description->title, $description->content, $block->image()?->id(), $block->position(), $block->isActive()),
        );
    }

    /**
     * The fields of the data file over the existing ones; keywords and H1 absent in the file and the other fields stay as they are.
     */
    private static function seoData(GameSeoSpec $seo, ?SeoFields $current): SeoFieldsData
    {
        return new SeoFieldsData(
            $seo->metaTitle,
            $seo->metaDescription,
            $seo->metaKeywords ?? $current?->metaKeywords,
            $seo->h1 ?? $current?->h1,
            $current?->ogTitle,
            $current?->ogDescription,
            $current?->ogImage?->id(),
            $current?->canonicalUrl,
            $current?->robots,
            $current?->textTitle,
            $current?->text,
        );
    }

    private static function seoDiffers(GameSeoSpec $seo, SeoFields $current): bool
    {
        if (!self::same($seo->metaTitle, $current->metaTitle) || !self::same($seo->metaDescription, $current->metaDescription)) {
            return true;
        }

        if (null !== $seo->metaKeywords && !self::same($seo->metaKeywords, $current->metaKeywords)) {
            return true;
        }

        return null !== $seo->h1 && !self::same($seo->h1, $current->h1);
    }

    private static function same(?LocalizedText $expected, ?LocalizedText $actual): bool
    {
        return $expected?->toArray() === $actual?->toArray();
    }

    private function hasTemplate(Game $game): bool
    {
        return [] !== $this->templates->paginate(new PageRequest(1, 1), $game->id())->items;
    }

    /**
     * @return list<string>
     */
    private function groupCodes(Game $game): array
    {
        return array_map(static fn ($group): string => $group->code(), $this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items);
    }

    private function seoEntry(Game $game): ?SeoEntry
    {
        return $this->seoEntries->findByPageKey(SeoEntry::key(SeoPageType::Game, $game, null));
    }

    /**
     * @param list<MediaFile> $uploaded
     */
    private function uploadLogo(GameSpec $spec, array &$uploaded): MediaFile
    {
        $file = $this->media->upload(new UploadedImage($spec->logo->path, $spec->logo->mimeType));
        $uploaded[] = $file;

        return $file;
    }
}
