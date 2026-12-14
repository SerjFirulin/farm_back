<?php

declare(strict_types=1);

namespace App\Seo\Application\Import;

use App\Catalog\Application\Public\GameLandingPages;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\RateGroup;
use App\Seo\Application\LandingPageDataException;
use App\Seo\Application\LandingPageDefaults;
use App\Seo\Application\LandingPageTexts;
use App\Seo\Application\SeoCacheTags;
use App\Seo\Domain\Model\SeoEntry;
use App\Seo\Domain\Model\SeoFields;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Domain\SeoEntryRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\LocalizedText;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fills the manual SEO of the Lineage 2 rate group pages and the openings page with the default texts and replaces
 * the title, H1 and keywords of the Lineage 2 game page (T-122).
 *
 * A page that already has an SEO entry is skipped as a whole, so the values edited in the admin panel stay. A field of
 * the game page gets the new value only when it is empty or still holds the old value of app/data/seo/lineage-2-game-page.json
 * ({"field": {"from": {...}, "to": {...}}}); a field with another value was edited in the admin panel and stays.
 * A repeated run changes nothing. Everything is written in one transaction.
 */
final readonly class LandingSeoImport
{
    private const array GAME_PAGE_FIELDS = ['meta_title', 'h1', 'meta_keywords'];

    public function __construct(
        private LandingPageDefaults $defaults,
        private GameRepository $games,
        private SeoEntryRepository $entries,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
        #[Autowire(param: 'app.game_page_seo_file')]
        private string $gamePageFile,
    ) {
    }

    /**
     * @throws LandingPageDataException when a data file is wrong or the game does not exist
     */
    public function run(bool $execute): LandingSeoImportReport
    {
        $texts = $this->defaults->all();
        $replacements = $this->gamePageReplacements();
        $game = $this->games->findBySlug(GameLandingPages::GAME_SLUG)
            ?? throw new LandingPageDataException(\sprintf('Game "%s" does not exist in the catalog.', GameLandingPages::GAME_SLUG));

        $toCreate = [];
        $existing = [];

        foreach ($texts as $page => $pageTexts) {
            $rateGroup = LandingPageDefaults::NEW_SERVERS_PAGE === $page ? null : self::rateGroup($page);
            $pageType = null === $rateGroup ? SeoPageType::NewServers : SeoPageType::RateGroup;

            if (null === $this->entries->findByPageKey(SeoEntry::key($pageType, $game, null, $rateGroup))) {
                $toCreate[$page] = [$pageType, $rateGroup, $pageTexts];
            } else {
                $existing[] = $page;
            }
        }

        $gameEntry = $this->entries->findByPageKey(SeoEntry::key(SeoPageType::Game, $game, null));
        $current = $gameEntry?->fields();
        $values = ['meta_title' => $current?->metaTitle, 'h1' => $current?->h1, 'meta_keywords' => $current?->metaKeywords];
        $changed = [];
        $kept = [];

        foreach ($replacements as $field => [$from, $to]) {
            $value = $values[$field];

            if (null === $value || self::same($value, $from)) {
                $values[$field] = $to;
                $changed[] = $field;
            } elseif (!self::same($value, $to)) {
                $kept[] = $field;
            }
        }

        if ($execute && ([] !== $toCreate || [] !== $changed)) {
            $this->transactions->transactional(function () use ($toCreate, $game, $gameEntry, $current, $values, $changed): void {
                $now = $this->clock->now();

                foreach ($toCreate as [$pageType, $rateGroup, $pageTexts]) {
                    $this->entries->save(new SeoEntry($pageType, $game, null, self::defaultFields($pageTexts), $now, $rateGroup));
                }

                if ([] !== $changed) {
                    $this->saveGamePage($game, $gameEntry, $current, $values, $now);
                }
            });

            $this->cache->invalidateTags([SeoCacheTags::SEO]);
        }

        return new LandingSeoImportReport($execute, array_keys($toCreate), $existing, $changed, $kept);
    }

    /**
     * @param array<string, ?LocalizedText> $values meta_title, h1 and meta_keywords
     */
    private function saveGamePage(Game $game, ?SeoEntry $entry, ?SeoFields $current, array $values, \DateTimeImmutable $now): void
    {
        $fields = new SeoFields(
            $values['meta_title'] ?? null,
            $current?->metaDescription,
            $values['meta_keywords'] ?? null,
            $values['h1'] ?? null,
            $current?->ogTitle,
            $current?->ogDescription,
            $current?->ogImage,
            $current?->canonicalUrl,
            $current?->robots,
        );

        if (null === $entry) {
            $entry = new SeoEntry(SeoPageType::Game, $game, null, $fields, $now);
        } else {
            $entry->change($fields, $now);
        }

        $this->entries->save($entry);
    }

    private static function defaultFields(LandingPageTexts $texts): SeoFields
    {
        return new SeoFields($texts->metaTitle, $texts->metaDescription, null, $texts->h1, null, null, null, null, null, $texts->textTitle, $texts->text);
    }

    private static function rateGroup(string $page): string
    {
        foreach (RateGroup::cases() as $group) {
            if (LandingPageDefaults::rateGroupPage($group) === $page) {
                return $group->value;
            }
        }

        throw new \LogicException(\sprintf('Page "%s" is not a rate group page.', $page));
    }

    private static function same(LocalizedText $a, LocalizedText $b): bool
    {
        return $a->toArray() === $b->toArray();
    }

    /**
     * @return array<string, array{LocalizedText, LocalizedText}> field => [old value, new value]
     *
     * @throws LandingPageDataException
     */
    private function gamePageReplacements(): array
    {
        if (!is_file($this->gamePageFile) || !is_readable($this->gamePageFile)) {
            throw new LandingPageDataException(\sprintf('Data file "%s" does not exist.', $this->gamePageFile));
        }

        try {
            $data = json_decode((string) file_get_contents($this->gamePageFile), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new LandingPageDataException('The game page data file is not valid JSON: '.$e->getMessage(), 0, $e);
        }

        if (!\is_array($data) || [] !== array_diff(array_map('strval', array_keys($data)), self::GAME_PAGE_FIELDS)) {
            throw new LandingPageDataException(\sprintf('The game page data file may only have the fields: %s.', implode(', ', self::GAME_PAGE_FIELDS)));
        }

        $replacements = [];

        foreach ($data as $field => $change) {
            if (!\is_array($change) || !\is_array($change['from'] ?? null) || !\is_array($change['to'] ?? null)) {
                throw new LandingPageDataException(\sprintf('Field "%s" must have "from" and "to" texts.', $field));
            }

            try {
                $replacements[(string) $field] = [new LocalizedText($change['from']), new LocalizedText($change['to'])];
            } catch (\InvalidArgumentException $e) {
                throw new LandingPageDataException(\sprintf('Field "%s": %s', $field, $e->getMessage()), 0, $e);
            }
        }

        return $replacements;
    }
}
