<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Reads the data file of the games (see app/data/games/games.json). Texts are pairs [ru, en], options are [value, ru, en];
 * positions of the fields and groups follow the order in the file in steps of 10 and 1.
 *
 * @phpstan-type TextPair array{0: string, 1: string}
 * @phpstan-type FieldData array{key: string, type: string, label: TextPair, required?: bool, filterable?: bool, options?: list<array{0: string, 1: string, 2: string}>}
 * @phpstan-type GroupData array{code: string, title: TextPair, sort: string, limit: int|null}
 * @phpstan-type GameData array{slug: string, name: TextPair, position: int, logo: string, seo: array{title: TextPair, description: TextPair, keywords: TextPair}, template: array{name: string, fields: list<FieldData>}}
 */
final readonly class GamesDataLoader
{
    /** Games that exist already and must never be touched by this import. */
    public const array PROTECTED_SLUGS = ['lineage-2', 'poe2'];

    /**
     * @return list<GameSpec>
     *
     * @throws GamesDataException
     */
    public function load(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new GamesDataException(\sprintf('Data file "%s" does not exist.', $file));
        }

        try {
            /** @var array{groups: list<GroupData>, games: list<GameData>} $data */
            $data = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
            $groups = $this->groups($data['groups']);
            $specs = [];
            foreach ($data['games'] as $game) {
                $specs[] = $this->game($game, $groups, \dirname($file).'/logos');
            }
        } catch (\JsonException|\InvalidArgumentException|\TypeError|\ErrorException|\ValueError|DomainRuleViolation $e) {
            throw new GamesDataException('The data file is wrong: '.$e->getMessage(), 0, $e);
        }

        $slugs = array_map(static fn (GameSpec $spec): string => $spec->slug, $specs);
        if ([] === $specs || \count($slugs) !== \count(array_unique($slugs))) {
            throw new GamesDataException('The data file must have games with unique slugs.');
        }

        return $specs;
    }

    /**
     * @param list<GroupData> $items
     *
     * @return list<GroupSpec>
     */
    private function groups(array $items): array
    {
        if ([] === $items) {
            throw new GamesDataException('The data file has no "groups".');
        }

        $groups = [];
        foreach ($items as $index => $item) {
            $groups[] = new GroupSpec($item['code'], $this->text($item['title']), $index + 1, ServerGroupSortMode::from($item['sort']), $item['limit']);
        }

        return $groups;
    }

    /**
     * @param GameData        $game
     * @param list<GroupSpec> $groups
     */
    private function game(array $game, array $groups, string $logoDirectory): GameSpec
    {
        $slug = $game['slug'];
        if (\in_array($slug, self::PROTECTED_SLUGS, true)) {
            throw new GamesDataException(\sprintf('Game "%s" must not be changed by this import.', $slug));
        }

        $logo = $logoDirectory.'/'.basename($game['logo']);
        if (!is_file($logo)) {
            throw new GamesDataException(\sprintf('Logo file "%s" of the game "%s" does not exist.', $logo, $slug));
        }

        $fields = [];
        foreach ($game['template']['fields'] as $index => $field) {
            $options = array_map(
                fn (array $option): AttributeOption => new AttributeOption($option[0], $this->text([$option[1], $option[2]])),
                $field['options'] ?? [],
            );
            $fields[] = new AttributeField(
                $field['key'],
                AttributeType::from($field['type']),
                $this->text($field['label']),
                $field['required'] ?? false,
                $field['filterable'] ?? false,
                ($index + 1) * 10,
                $options,
            );
        }

        return new GameSpec(
            $slug,
            $this->text($game['name']),
            $game['position'],
            $logo,
            $game['template']['name'],
            $fields,
            $groups,
            $this->text($game['seo']['title']),
            $this->text($game['seo']['description']),
            $this->text($game['seo']['keywords']),
        );
    }

    /**
     * @param TextPair $pair
     */
    private function text(array $pair): LocalizedText
    {
        return new LocalizedText(['ru' => $pair[0], 'en' => $pair[1]]);
    }
}
