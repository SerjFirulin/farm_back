<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

use App\Catalog\Application\Admin\AttributeTemplateAdministration;
use App\Catalog\Application\Admin\AttributeTemplateData;
use App\Catalog\Application\Admin\PlacementAdministration;
use App\Catalog\Application\Admin\ServerAdministration;
use App\Catalog\Application\Admin\ServerData;
use App\Catalog\Domain\Attribute\AttributeValueInput;
use App\Catalog\Domain\AttributeTemplateRepository;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementTerms;
use App\Catalog\Domain\Model\PlacementType;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerProfile;
use App\Catalog\Domain\PlacementRepository;
use App\Catalog\Domain\ServerGroupRepository;
use App\Catalog\Domain\ServerRepository;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Adds Lineage 2 servers announced on l2oops.com to the catalog as ordinary (not Premium) active servers.
 *
 * Duplicate key: normalized site + chronicle + rate. Existing servers are never changed or deleted.
 * The write is atomic: either all new servers and placements are stored or none.
 */
final readonly class L2oopsImport
{
    public const string GAME_SLUG = 'lineage-2';
    public const string TEMPLATE_NAME = 'Lineage 2: l2oops import';
    public const string GROUP_UPCOMING = 'upcoming';
    public const string GROUP_OPENED = 'opened';
    public const string CHRONICLES = 'chronicles';
    public const string RATES = 'rates';
    /** New chronicle or rate variants one run may add to the template. */
    public const int MAX_NEW_OPTIONS = 20;

    public function __construct(
        private L2oopsPageFetcher $fetcher,
        private L2oopsListParser $parser,
        private GameRepository $games,
        private AttributeTemplateRepository $templates,
        private ServerRepository $servers,
        private ServerGroupRepository $groups,
        private PlacementRepository $placements,
        private ServerAdministration $serverAdministration,
        private PlacementAdministration $placementAdministration,
        private AttributeTemplateAdministration $templateAdministration,
        private TransactionManager $transactions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int $placementDays term of the standard placement, counted from the import time
     *
     * @throws L2oopsSourceException
     */
    public function run(bool $execute, int $placementDays): L2oopsImportReport
    {
        if ($placementDays < 1) {
            throw new \InvalidArgumentException('Placement term must be at least one day.');
        }

        $game = $this->game();
        $parsed = $this->parser->parse($this->fetcher->fetchMainPage());
        $now = $this->clock->now();

        $groups = $this->groupsByCode($game);
        $existing = $this->existingKeys($game);
        $seen = [];
        $known = $this->knownOptions($game);
        $newOptions = [self::CHRONICLES => [], self::RATES => []];

        $toAdd = [];
        $skipped = [];
        foreach ($parsed->records as $record) {
            $reason = $this->skipReason($record, $groups, $existing, $seen, $now);
            if (null === $reason) {
                $reason = $this->registerNewOptions($record, $known, $newOptions);
            }
            if (null !== $reason) {
                $skipped[] = ['record' => $record, 'reason' => $reason];

                continue;
            }
            $seen[(string) self::key($record)] = true;
            $toAdd[] = $record;
        }

        if ($execute && [] !== $toAdd) {
            $this->transactions->transactional(function () use ($game, $toAdd, $groups, $now, $placementDays): void {
                $template = $this->ensureTemplate($game, $toAdd);
                foreach ($toAdd as $record) {
                    $this->store($record, $template, $groups, $now, $placementDays);
                }
            });
        }

        return new L2oopsImportReport($execute, $now, $parsed->cardCount, \count($parsed->records), $toAdd, $skipped, $this->groupWarnings($toAdd, $groups, $now));
    }

    private function game(): Game
    {
        foreach ($this->games->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), self::GAME_SLUG)->items as $game) {
            if (self::GAME_SLUG === $game->slug()) {
                return $game;
            }
        }

        throw new L2oopsSourceException(\sprintf('Game "%s" does not exist in the catalog.', self::GAME_SLUG));
    }

    /**
     * @return array<string, ServerGroup>
     */
    private function groupsByCode(Game $game): array
    {
        $groups = [];
        foreach ($this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $group) {
            $groups[$group->code()] = $group;
        }

        return $groups;
    }

    /**
     * @return array<string, true>
     */
    private function existingKeys(Game $game): array
    {
        $keys = [];
        $page = 1;
        do {
            $result = $this->servers->paginate(new PageRequest($page, PageRequest::MAX_PER_PAGE), $game->id(), null);
            foreach ($result->items as $server) {
                $site = L2oopsCatalogValues::normalizeSite($server->url());
                if (null === $site) {
                    continue;
                }
                $values = $server->attributes()->values;
                foreach (L2oopsCatalogValues::storedSlugs($values[self::CHRONICLES] ?? null) as $chronicle) {
                    foreach (L2oopsCatalogValues::storedSlugs($values[self::RATES] ?? null) as $rate) {
                        $keys[$site.'|'.$chronicle.'|'.$rate] = true;
                    }
                }
            }
            ++$page;
        } while ([] !== $result->items && ($page - 1) * PageRequest::MAX_PER_PAGE < $result->total);

        return $keys;
    }

    /**
     * @param array<string, ServerGroup> $groups
     * @param array<string, true>        $existing keys of servers already in the catalog
     * @param array<string, true>        $seen     keys of announcements accepted earlier in this run
     */
    private function skipReason(L2oopsServerRecord $record, array $groups, array $existing, array $seen, \DateTimeImmutable $now): ?L2oopsSkipReason
    {
        if (null === $record->site) {
            return L2oopsSkipReason::NoSite;
        }
        if (!L2oopsCatalogValues::isSupportedRate($record->rate) || !L2oopsCatalogValues::isSupportedChronicle($record->chronicle) || null === self::key($record)) {
            return L2oopsSkipReason::UnsupportedData;
        }
        if (!isset($groups[$this->groupCode($record, $now)])) {
            return L2oopsSkipReason::NoGroup;
        }
        $key = (string) self::key($record);
        if (isset($existing[$key])) {
            return L2oopsSkipReason::AlreadyInCatalog;
        }
        if (isset($seen[$key])) {
            return L2oopsSkipReason::DuplicateInSource;
        }

        return null;
    }

    private static function key(L2oopsServerRecord $record): ?string
    {
        $site = null === $record->site ? null : L2oopsCatalogValues::normalizeSite($record->site);
        $chronicle = L2oopsCatalogValues::slug($record->chronicle);
        $rate = L2oopsCatalogValues::slug($record->rate);
        if (null === $site || null === $chronicle || null === $rate) {
            return null;
        }

        return $site.'|'.$chronicle.'|'.$rate;
    }

    private function groupCode(L2oopsServerRecord $record, \DateTimeImmutable $now): string
    {
        return $record->openingDate > $now->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0) ? self::GROUP_UPCOMING : self::GROUP_OPENED;
    }

    /**
     * @return array<string, list<string>> option values already in the template of the import
     */
    private function knownOptions(Game $game): array
    {
        $known = [self::CHRONICLES => [], self::RATES => []];
        foreach ($this->templates->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $template) {
            if (self::TEMPLATE_NAME !== $template->name()) {
                continue;
            }
            foreach ($template->fields() as $field) {
                if (\array_key_exists($field->key, $known)) {
                    $known[$field->key] = array_map(static fn (AttributeOption $o): string => $o->value, $field->options);
                }
            }
        }

        return $known;
    }

    /**
     * Counts the variants that the template does not have yet; too many new ones in one run look like a broken or hostile source.
     *
     * @param array<string, list<string>> $known
     * @param array<string, list<string>> $newOptions
     */
    private function registerNewOptions(L2oopsServerRecord $record, array $known, array &$newOptions): ?L2oopsSkipReason
    {
        $values = [
            self::CHRONICLES => (string) L2oopsCatalogValues::slug($record->chronicle),
            self::RATES => (string) L2oopsCatalogValues::slug($record->rate),
        ];
        $additions = [];
        foreach ($values as $key => $value) {
            if (\in_array($value, $known[$key], true) || \in_array($value, $newOptions[$key], true)) {
                continue;
            }
            if (\count($newOptions[$key]) + 1 > self::MAX_NEW_OPTIONS) {
                return L2oopsSkipReason::UnsupportedData;
            }
            $additions[$key] = $value;
        }
        foreach ($additions as $key => $value) {
            $newOptions[$key][] = $value;
        }

        return null;
    }

    /**
     * Servers that will not be shown: the group is switched off or its limit is exceeded.
     *
     * @param list<L2oopsServerRecord>   $toAdd
     * @param array<string, ServerGroup> $groups
     *
     * @return list<L2oopsGroupWarning>
     */
    private function groupWarnings(array $toAdd, array $groups, \DateTimeImmutable $now): array
    {
        $perGroup = [];
        foreach ($toAdd as $record) {
            $code = $this->groupCode($record, $now);
            $perGroup[$code] = ($perGroup[$code] ?? 0) + 1;
        }

        $warnings = [];
        foreach ($perGroup as $code => $count) {
            $group = $groups[$code];
            $title = $group->title()->toArray()['ru'] ?? $code;
            if (!$group->isActive()) {
                $warnings[] = new L2oopsGroupWarning($code, $title, L2oopsGroupWarning::INACTIVE, $count);

                continue;
            }
            $limit = $group->serversLimit();
            if (null === $limit) {
                continue;
            }
            $current = $this->placements->paginate(new PageRequest(1, 1), null, $group->id(), PlacementStatus::Active)->total;
            $hidden = $current + $count - $limit;
            if ($hidden > 0) {
                $warnings[] = new L2oopsGroupWarning($code, $title, L2oopsGroupWarning::LIMIT, min($hidden, $count), $limit);
            }
        }

        return $warnings;
    }

    /**
     * @param list<L2oopsServerRecord> $toAdd
     */
    private function ensureTemplate(Game $game, array $toAdd): AttributeTemplate
    {
        $chronicles = [];
        $rates = [];
        foreach ($toAdd as $record) {
            $chronicles[(string) L2oopsCatalogValues::slug($record->chronicle)] = $record->chronicle;
            $rates[(string) L2oopsCatalogValues::slug($record->rate)] = $record->rate;
        }

        $template = null;
        foreach ($this->templates->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $candidate) {
            if (self::TEMPLATE_NAME === $candidate->name()) {
                $template = $candidate;
            }
        }

        if (null === $template) {
            return $this->templateAdministration->create($game->id(), $this->templateData($chronicles, $rates));
        }

        foreach ($template->fields() as $field) {
            if (self::CHRONICLES === $field->key) {
                $chronicles = $this->mergeOptions($field, $chronicles);
            }
            if (self::RATES === $field->key) {
                $rates = $this->mergeOptions($field, $rates);
            }
        }

        $data = $this->templateData($chronicles, $rates);
        if ($this->optionValues($template) === $this->optionValues($data->fields)) {
            return $template;
        }

        return $this->templateAdministration->update($template->id(), $data);
    }

    /**
     * @param array<string, string> $needed value => label
     *
     * @return array<string, string> existing options first, then new ones
     */
    private function mergeOptions(AttributeField $field, array $needed): array
    {
        $merged = [];
        foreach ($field->options as $option) {
            $merged[$option->value] = $option->label->toArray()['ru'] ?? $option->value;
        }

        return $merged + $needed;
    }

    /**
     * @param AttributeTemplate|list<AttributeField> $source
     *
     * @return array<string, list<string>>
     */
    private function optionValues(AttributeTemplate|array $source): array
    {
        $fields = $source instanceof AttributeTemplate ? $source->fields() : $source;
        $values = [];
        foreach ($fields as $field) {
            $values[$field->key] = array_map(static fn (AttributeOption $o): string => $o->value, $field->options);
        }

        return $values;
    }

    /**
     * @param array<string, string> $chronicles value => label
     * @param array<string, string> $rates      value => label
     */
    private function templateData(array $chronicles, array $rates): AttributeTemplateData
    {
        return new AttributeTemplateData(self::TEMPLATE_NAME, 'Created by the l2oops.com import: chronicles and rates of imported servers.', [
            new AttributeField(self::CHRONICLES, AttributeType::Select, new LocalizedText(['ru' => 'Хроники', 'en' => 'Chronicles']), true, true, 10, $this->options($chronicles)),
            new AttributeField(self::RATES, AttributeType::Select, new LocalizedText(['ru' => 'Рейты', 'en' => 'Rates']), true, true, 20, $this->options($rates)),
        ]);
    }

    /**
     * @param array<string, string> $labels value => label
     *
     * @return list<AttributeOption>
     */
    private function options(array $labels): array
    {
        $options = [];
        foreach ($labels as $value => $label) {
            $options[] = new AttributeOption((string) $value, new LocalizedText(['ru' => $label, 'en' => $label]));
        }

        return $options;
    }

    /**
     * @param array<string, ServerGroup> $groups
     */
    private function store(L2oopsServerRecord $record, AttributeTemplate $template, array $groups, \DateTimeImmutable $now, int $placementDays): void
    {
        $server = $this->serverAdministration->create($template->game()->id(), new ServerData(
            $template->id(),
            new ServerProfile($record->name, (string) $record->site, null, 0, 0, null, $record->openingDate, null),
            [
                new AttributeValueInput(self::CHRONICLES, L2oopsCatalogValues::slug($record->chronicle)),
                new AttributeValueInput(self::RATES, L2oopsCatalogValues::slug($record->rate)),
            ],
            [],
            true,
            null,
        ));

        $this->placementAdministration->create(
            $server->id(),
            $groups[$this->groupCode($record, $now)]->id(),
            new PlacementTerms(PlacementType::Standard, null, $now, $now->modify(\sprintf('+%d days', $placementDays))),
        );
    }
}
