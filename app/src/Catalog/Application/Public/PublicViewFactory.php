<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Application\Public\View\CatalogEntry;
use App\Catalog\Application\Public\View\CatalogGroup;
use App\Catalog\Application\Public\View\PublicAttribute;
use App\Catalog\Application\Public\View\PublicChronicle;
use App\Catalog\Application\Public\View\PublicFilter;
use App\Catalog\Application\Public\View\PublicFilterOption;
use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Application\Public\View\PublicRateGroup;
use App\Catalog\Application\Public\View\PublicServer;
use App\Catalog\Domain\Attribute\ServerAttributeResolver;
use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\RateGroup;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Media\Application\MediaUrls;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds public read models in the request language, falling back to the main language.
 */
final readonly class PublicViewFactory
{
    private Locale $mainLocale;

    public function __construct(
        private ServerAttributeResolver $attributeResolver,
        private MediaUrls $media,
        #[Autowire(param: 'kernel.default_locale')]
        string $mainLocale,
    ) {
        $this->mainLocale = Locale::from($mainLocale);
    }

    public function game(Game $game, Locale $locale): PublicGame
    {
        return new PublicGame($game->id(), $game->slug(), $game->name()->resolve($locale, $this->mainLocale), $this->url($game->logo()));
    }

    public function chronicle(Chronicle $chronicle, int $serversCount, Locale $locale): PublicChronicle
    {
        return new PublicChronicle($chronicle->code, $chronicle->name->resolve($locale, $this->mainLocale), $serversCount);
    }

    public function rateGroup(RateGroup $group, int $serversCount, Locale $locale): PublicRateGroup
    {
        return new PublicRateGroup($group->value, $group->name()->resolve($locale, $this->mainLocale), $serversCount);
    }

    /**
     * @param list<CatalogEntry> $entries
     */
    public function group(ServerGroup $group, array $entries, Locale $locale): CatalogGroup
    {
        return new CatalogGroup($group->id(), $group->code(), $group->title()->resolve($locale, $this->mainLocale), $group->displayMode(), $entries);
    }

    public function server(Server $server, Locale $locale): PublicServer
    {
        $attributes = [];

        foreach ($this->attributeResolver->resolve($server->template(), $server->attributes()) as $item) {
            $value = $item['value'];

            if (AttributeType::Text->value === $item['type'] && \is_array($value)) {
                $value = $this->text($value, $locale);
            }

            $rawLabel = $item['value_label'] ?? null;
            $valueLabel = null;

            if (AttributeType::MultiSelect->value === $item['type'] && \is_array($rawLabel)) {
                $valueLabel = [];

                foreach ($rawLabel as $label) {
                    if (\is_array($label)) {
                        $valueLabel[] = $this->text($label, $locale);
                    }
                }
            } elseif (AttributeType::Select->value === $item['type'] && \is_array($rawLabel)) {
                $valueLabel = $this->text($rawLabel, $locale);
            }

            $attributes[] = new PublicAttribute($item['key'], $item['type'], $this->text($item['label'], $locale), $value, $valueLabel);
        }

        return new PublicServer(
            $server->id(),
            $server->name(),
            $server->url(),
            $this->url($server->logo()),
            $server->isVip(),
            $server->description()?->resolve($locale, $this->mainLocale),
            $server->likesCount(),
            $server->online(),
            $server->maxOnline(),
            $server->openingDate()?->format('Y-m-d'),
            $server->openingTime()?->format('H:i'),
            $attributes,
            false,
        );
    }

    /**
     * Filterable template fields of the game merged by key: the first template defining a key sets its type
     * and label, options of all templates with the same key and type are combined.
     *
     * @param list<AttributeTemplate> $templates
     *
     * @return array<string, array{field: AttributeField, options: array<string, LocalizedText>}>
     */
    public function filterDefinitions(array $templates): array
    {
        $definitions = [];

        foreach ($templates as $template) {
            foreach ($template->fields() as $field) {
                if (!$field->filterable) {
                    continue;
                }

                $definitions[$field->key] ??= ['field' => $field, 'options' => []];

                if ($definitions[$field->key]['field']->type !== $field->type) {
                    continue;
                }

                foreach ($field->options as $option) {
                    $definitions[$field->key]['options'][$option->value] ??= $option->label;
                }
            }
        }

        return $definitions;
    }

    /**
     * With $rateGroups (the game has rate group pages) options of the "rates" filter get their group (T-160).
     *
     * @param array<string, array{field: AttributeField, options: array<string, LocalizedText>}> $definitions
     *
     * @return list<PublicFilter>
     */
    public function filters(array $definitions, Locale $locale, bool $rateGroups): array
    {
        $filters = [];

        foreach ($definitions as $key => $definition) {
            $options = [];
            $withRateGroup = $rateGroups && RateGroup::ATTRIBUTE_KEY === $key;

            foreach ($definition['options'] as $value => $label) {
                // PHP turns array keys made of digits into integers.
                $value = (string) $value;
                $options[] = new PublicFilterOption(
                    $value,
                    $label->resolve($locale, $this->mainLocale),
                    $withRateGroup ? RateGroup::ofValue($value)?->value : null,
                );
            }

            $filters[] = new PublicFilter(
                $key,
                $definition['field']->type->value,
                $definition['field']->label->resolve($locale, $this->mainLocale),
                $options,
            );
        }

        return $filters;
    }

    private function url(?MediaFile $file): ?string
    {
        return null === $file ? null : $this->media->url($file);
    }

    /**
     * @param array<array-key, mixed> $translations locale => text, as stored in JSON
     */
    private function text(array $translations, Locale $locale): string
    {
        return (new LocalizedText($translations))->resolve($locale, $this->mainLocale);
    }
}
