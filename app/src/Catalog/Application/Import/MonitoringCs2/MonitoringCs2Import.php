<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

use App\Catalog\Application\Admin\AttributeTemplateAdministration;
use App\Catalog\Application\Admin\AttributeTemplateData;
use App\Catalog\Application\Admin\PlacementAdministration;
use App\Catalog\Application\Admin\ServerAdministration;
use App\Catalog\Application\Admin\ServerData;
use App\Catalog\Application\Public\CatalogCacheTags;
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
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\LocalizedText;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;
use Symfony\Component\Intl\Countries;

/**
 * Adds Counter-Strike 2 servers of the monitoringcs2.com public API to the group "new" of the game cs2 (T-118, contract §6)
 * as ordinary active servers without the VIP mark (T-136). Duplicate key: the address "ip:port" of any server of the game, added by hand or imported.
 * Existing servers are never changed or deleted; online, likes and descriptions of the source are not taken.
 * The write is atomic: either all new servers, placements and template options are stored or none.
 */
final readonly class MonitoringCs2Import
{
    public const string GAME_SLUG = 'cs2';
    public const string TEMPLATE_NAME = 'CS2: сервер';
    public const string GROUP = 'new';
    public const string ADDRESS = 'ip';
    public const string MODE = 'mode';
    public const string COUNTRY = 'country';
    public const string SLOTS = 'slots';
    public const int MAX_LIMIT = 500;
    /** New mode and country options one run may add to the template; more look like a broken or hostile source. */
    public const int MAX_NEW_OPTIONS = 20;

    public function __construct(
        private Cs2ServerListFetcher $fetcher,
        private Cs2ServerListParser $parser,
        private GameRepository $games,
        private AttributeTemplateRepository $templates,
        private ServerRepository $servers,
        private ServerGroupRepository $groups,
        private PlacementRepository $placements,
        private ServerAdministration $serverAdministration,
        private PlacementAdministration $placementAdministration,
        private AttributeTemplateAdministration $templateAdministration,
        private TransactionManager $transactions,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int $limit         first servers of the source rating to take, 1-500
     * @param int $placementDays term of the standard placement, counted from the import time
     *
     * @throws Cs2SourceException
     */
    public function run(bool $execute, int $limit, int $placementDays): Cs2ImportReport
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new \InvalidArgumentException(\sprintf('Limit must be from 1 to %d.', self::MAX_LIMIT));
        }
        if ($placementDays < 1) {
            throw new \InvalidArgumentException('Placement term must be at least one day.');
        }

        $game = $this->game();
        $template = $this->template($game);
        $group = $this->group($game);

        $parsed = $this->parser->parse($this->fetcher->fetch($limit), $limit);
        $now = $this->clock->now();

        $existing = $this->existingAddresses($game);
        $options = [self::MODE => $this->optionValues($template, self::MODE), self::COUNTRY => $this->optionValues($template, self::COUNTRY)];
        $newOptions = [self::MODE => [], self::COUNTRY => []];
        $warnings = [];

        $added = [];
        $skipped = [];
        $seen = [];
        foreach ($parsed->records as $record) {
            $key = self::addressKey($record->address);
            if (isset($existing[$key])) {
                $skipped[] = ['record' => $record, 'reason' => Cs2SkipReason::AlreadyInCatalog];

                continue;
            }
            if (isset($seen[$key])) {
                $skipped[] = ['record' => $record, 'reason' => Cs2SkipReason::DuplicateInSource];

                continue;
            }
            $seen[$key] = true;

            $modes = [];
            foreach ($record->modes as $mode) {
                $value = Cs2CatalogValues::modeValue($mode);
                if (null !== $value && $this->accept(self::MODE, $value, $mode, $options, $newOptions, $warnings, $record)) {
                    $modes[] = $value;
                }
            }

            $country = $record->country;
            if (null !== $country && !Countries::exists(strtoupper($country))) {
                $warnings[] = \sprintf('Server "%s": unknown country code "%s", the country is left empty.', $record->name, $country);
                $country = null;
            }
            if (null !== $country && !$this->accept(self::COUNTRY, $country, $country, $options, $newOptions, $warnings, $record)) {
                $country = null;
            }

            $added[] = new Cs2ImportItem($record, array_values(array_unique($modes)), $country);
        }

        $warnings = [...$warnings, ...$this->groupWarnings($group, \count($added))];

        if ($execute && [] !== $added) {
            $this->transactions->transactional(function () use ($template, $group, $added, $newOptions, $now, $placementDays): void {
                $stored = $this->extendTemplate($template, $newOptions);
                foreach ($added as $item) {
                    $this->store($item, $stored, $group, $now, $placementDays);
                }
            });
            $this->cache->invalidateTags([CatalogCacheTags::GAMES, CatalogCacheTags::game($game->id())]);
        }

        return new Cs2ImportReport(
            $execute,
            $now,
            $limit,
            $parsed->received,
            $added,
            $skipped,
            $parsed->invalid,
            array_filter(array_map(static fn (array $values): array => array_map(strval(...), array_keys($values)), $newOptions)),
            $warnings,
        );
    }

    private function game(): Game
    {
        foreach ($this->games->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), self::GAME_SLUG)->items as $game) {
            if (self::GAME_SLUG === $game->slug()) {
                return $game;
            }
        }

        throw new Cs2SourceException(\sprintf('Game "%s" does not exist in the catalog.', self::GAME_SLUG));
    }

    private function template(Game $game): AttributeTemplate
    {
        foreach ($this->templates->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $template) {
            if (self::TEMPLATE_NAME !== $template->name()) {
                continue;
            }

            $address = $template->field(self::ADDRESS);
            $mode = $template->field(self::MODE);
            $country = $template->field(self::COUNTRY);
            $slots = $template->field(self::SLOTS);
            if (AttributeType::Text === $address?->type && AttributeType::MultiSelect === $mode?->type
                && AttributeType::Select === $country?->type && AttributeType::Number === $slots?->type) {
                return $template;
            }

            throw new Cs2SourceException(\sprintf('Template "%s" has no fields ip, mode, country and slots of the T-118 contract: apply the migrations first.', self::TEMPLATE_NAME));
        }

        throw new Cs2SourceException(\sprintf('Game "%s" has no template "%s".', self::GAME_SLUG, self::TEMPLATE_NAME));
    }

    private function group(Game $game): ServerGroup
    {
        foreach ($this->groups->paginate(new PageRequest(1, PageRequest::MAX_PER_PAGE), $game->id())->items as $group) {
            if (self::GROUP === $group->code()) {
                return $group;
            }
        }

        throw new Cs2SourceException(\sprintf('Game "%s" has no group "%s".', self::GAME_SLUG, self::GROUP));
    }

    /**
     * Addresses of all servers of the game, active or not, whatever their template.
     *
     * @return array<string, true>
     */
    private function existingAddresses(Game $game): array
    {
        $keys = [];
        $page = 1;
        do {
            $result = $this->servers->paginate(new PageRequest($page, PageRequest::MAX_PER_PAGE), $game->id(), null);
            foreach ($result->items as $server) {
                $value = $server->attributes()->values[self::ADDRESS] ?? null;
                foreach (\is_array($value) ? $value : [$value] as $address) {
                    if (\is_string($address)) {
                        $keys[self::addressKey($address)] = true;
                    }
                }
            }
            ++$page;
        } while ([] !== $result->items && ($page - 1) * PageRequest::MAX_PER_PAGE < $result->total);

        return $keys;
    }

    private static function addressKey(string $address): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $address));
    }

    /**
     * @return array<string, true>
     */
    private function optionValues(AttributeTemplate $template, string $key): array
    {
        $values = [];
        foreach ($template->field($key)->options ?? [] as $option) {
            $values[$option->value] = true;
        }

        return $values;
    }

    /**
     * Whether the value can be stored: it is an option already, or a new option fits into the limit of the run.
     *
     * @param array<string, array<string, true>>   $options
     * @param array<string, array<string, string>> $newOptions field key => value => label
     * @param list<string>                         $warnings
     */
    private function accept(string $field, string $value, string $label, array $options, array &$newOptions, array &$warnings, Cs2ServerRecord $record): bool
    {
        if (isset($options[$field][$value]) || isset($newOptions[$field][$value])) {
            return true;
        }

        if (\count($newOptions[self::MODE]) + \count($newOptions[self::COUNTRY]) >= self::MAX_NEW_OPTIONS) {
            $warnings[] = \sprintf('Server "%s": the limit of %d new options is reached, "%s" of the field %s is left out.', $record->name, self::MAX_NEW_OPTIONS, $label, $field);

            return false;
        }

        $newOptions[$field][$value] = $label;

        return true;
    }

    /**
     * @return list<string>
     */
    private function groupWarnings(ServerGroup $group, int $count): array
    {
        if (0 === $count) {
            return [];
        }

        if (!$group->isActive()) {
            return [\sprintf('Group "%s" is switched off: the %d added server(s) will not be shown until it is switched on.', self::GROUP, $count)];
        }

        $limit = $group->serversLimit();
        if (null === $limit) {
            return [];
        }

        $hidden = $this->placements->paginate(new PageRequest(1, 1), null, $group->id(), PlacementStatus::Active)->total + $count - $limit;

        return $hidden > 0
            ? [\sprintf('Group "%s" shows %d servers: %d of the added ones stay out of its block (they are in the server list of the game).', self::GROUP, $limit, min($hidden, $count))]
            : [];
    }

    /**
     * @param array<string, array<string, string>> $newOptions field key => value => label
     */
    private function extendTemplate(AttributeTemplate $template, array $newOptions): AttributeTemplate
    {
        if ([] === $newOptions[self::MODE] && [] === $newOptions[self::COUNTRY]) {
            return $template;
        }

        $fields = array_map(function (AttributeField $field) use ($newOptions): AttributeField {
            $additions = $newOptions[$field->key] ?? [];
            if ([] === $additions) {
                return $field;
            }

            $options = $field->options;
            foreach ($additions as $value => $label) {
                $options[] = new AttributeOption((string) $value, self::COUNTRY === $field->key ? self::countryName((string) $value) : new LocalizedText(['ru' => $label, 'en' => $label]));
            }

            return new AttributeField($field->key, $field->type, $field->label, $field->required, $field->filterable, $field->position, $options);
        }, $template->fields());

        return $this->templateAdministration->update($template->id(), new AttributeTemplateData($template->name(), $template->description(), $fields));
    }

    private static function countryName(string $code): LocalizedText
    {
        return new LocalizedText(['ru' => Countries::getName(strtoupper($code), 'ru'), 'en' => Countries::getName(strtoupper($code), 'en')]);
    }

    private function store(Cs2ImportItem $item, AttributeTemplate $template, ServerGroup $group, \DateTimeImmutable $now, int $placementDays): void
    {
        $attributes = [new AttributeValueInput(self::ADDRESS, ['ru' => $item->record->address])];
        if ([] !== $item->modes) {
            $attributes[] = new AttributeValueInput(self::MODE, $item->modes);
        }
        if (null !== $item->country) {
            $attributes[] = new AttributeValueInput(self::COUNTRY, $item->country);
        }
        if (null !== $item->record->slots) {
            $attributes[] = new AttributeValueInput(self::SLOTS, $item->record->slots);
        }

        $server = $this->serverAdministration->create($template->game()->id(), new ServerData(
            $template->id(),
            new ServerProfile($item->record->name, $item->record->sourceUrl(), null, 0, 0, null, null, null),
            $attributes,
            [],
            true,
            null,
            false,
        ));

        $this->placementAdministration->create(
            $server->id(),
            $group->id(),
            new PlacementTerms(PlacementType::Standard, null, $now, $now->modify(\sprintf('+%d days', $placementDays))),
        );
    }
}
