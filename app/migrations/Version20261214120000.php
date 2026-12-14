<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Intl\Countries;

/**
 * Data only (T-118, contract §5 and §7).
 *
 * 1. The promo card of Path of Exile 2 is hidden: the group "poe2_new_league" of the game poe2 is switched off. The server,
 *    its placement and texts stay; switching the group on brings the card back.
 * 2. Characteristic templates of the T-066 games are cleaned: Rust loses the option "official" and gets "rates" as a filter
 *    choice, World of Warcraft gets "rates" as a filter choice, Counter-Strike 2 gets the fields of the monitoringcs2.com API
 *    (mode, country, slots) instead of tickrate and region.
 *
 * Safe to repeat and to run when a game or template is missing (nothing changes). A template that servers already use is
 * left as it is with a warning: their values could stop matching the fields. Down switches the poe2 group back on;
 * the old templates are not restored. The migration does not clear the cache: run "cache:pool:clear app.tagged_cache" after it.
 *
 * @phpstan-type FieldData array{key: string, type: string, label: array<string, string>, required: bool, filterable: bool, position: int, options: list<array{value: string, label: array<string, string>}>}
 */
final class Version20261214120000 extends AbstractMigration
{
    private const string POE_SLUG = 'poe2';
    private const string POE_PROMO_GROUP = 'poe2_new_league';

    private const array RUST_RATES = [
        ['vanilla', 'Vanilla', 'Vanilla'], ['x2', 'x2', 'x2'], ['x3', 'x3', 'x3'], ['x5', 'x5', 'x5'], ['x10', 'x10', 'x10'], ['x100plus', 'x100 и выше', 'x100+'],
    ];

    private const array WOW_RATES = [
        ['x1', 'x1', 'x1'], ['x3', 'x3', 'x3'], ['x5', 'x5', 'x5'], ['x10', 'x10', 'x10'], ['x100', 'x100', 'x100'], ['fun', 'Fun', 'Fun'],
    ];

    private const array CS2_MODES = [
        ['public', 'Паблик', 'Public'], ['bhop', 'Bhop', 'Bhop'], ['awp', 'AWP', 'AWP'], ['dm', 'Deathmatch', 'Deathmatch'],
        ['retake', 'Retake', 'Retake'], ['surf', 'Surf', 'Surf'], ['zombie', 'Zombie', 'Zombie'], ['jail', 'JailBreak', 'JailBreak'],
        ['5v5', '5x5', '5x5'], ['duels', 'Дуэли', 'Duels'], ['minigame', 'Мини-игры', 'Minigames'], ['hvh', 'HvH', 'HvH'],
        ['random-skills', 'Случайные умения', 'Random Skills'], ['random-models', 'Случайные модели', 'Random Models'],
        ['wallhack', 'Wallhack', 'Wallhack'], ['wars', 'WARS', 'WARS'], ['maniac', 'Маньяк', 'Maniac'], ['warcraft', 'Warcraft', 'Warcraft'],
    ];

    /** Countries seen in the monitoringcs2.com API on 14.12.2026; the import adds others. */
    private const array CS2_COUNTRIES = ['ru', 'ua', 'kz', 'by', 'de', 'lt', 'ge', 'es', 'rs', 'fi', 'us', 'bg'];

    public function getDescription(): string
    {
        return 'T-118: hide the Path of Exile 2 promo card; clean the templates of Rust, World of Warcraft and Counter-Strike 2.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'UPDATE server_groups SET is_active = false, updated_at = :now
                WHERE code = :code AND is_active = true AND game_id = (SELECT id FROM games WHERE slug = :slug)',
            ['code' => self::POE_PROMO_GROUP, 'slug' => self::POE_SLUG, 'now' => $this->now()],
        );

        $this->changeTemplate('rust', 'Rust: сервер', fn (array $fields): array => $this->rust($fields));
        $this->changeTemplate('world-of-warcraft', 'WoW: сервер', fn (array $fields): array => $this->replaceField($fields, 'rates', $this->choice('rates', 'Рейты', 'Rates', self::WOW_RATES)));
        $this->changeTemplate('cs2', 'CS2: сервер', fn (array $fields): array => $this->cs2());
    }

    public function down(Schema $schema): void
    {
        $this->warnIf(true, 'The templates of Rust, World of Warcraft and Counter-Strike 2 are not restored.');

        $this->addSql(
            'UPDATE server_groups SET is_active = true, updated_at = :now
                WHERE code = :code AND is_active = false AND game_id = (SELECT id FROM games WHERE slug = :slug)',
            ['code' => self::POE_PROMO_GROUP, 'slug' => self::POE_SLUG, 'now' => $this->now()],
        );
    }

    /**
     * @param callable(list<FieldData>): list<FieldData> $change
     */
    private function changeTemplate(string $slug, string $name, callable $change): void
    {
        $template = $this->connection->fetchAssociative(
            'SELECT t.id, t.fields FROM attribute_templates t JOIN games g ON g.id = t.game_id WHERE g.slug = ? AND t.name = ?',
            [$slug, $name],
        );

        if (false === $template) {
            return;
        }

        /** @var list<FieldData> $fields */
        $fields = json_decode((string) $template['fields'], true, 512, \JSON_THROW_ON_ERROR);
        $changed = $change($fields);

        if (self::normalized($changed) === self::normalized($fields)) {
            return;
        }

        $servers = (int) $this->connection->fetchOne('SELECT count(*) FROM servers WHERE template_id = ?', [$template['id']]);
        if ($servers > 0) {
            $this->warnIf(true, \sprintf('Template "%s" of the game %s is used by %d server(s) and is left as it is.', $name, $slug, $servers));

            return;
        }

        $this->addSql(
            'UPDATE attribute_templates SET fields = :fields, updated_at = :now WHERE id = :id',
            ['fields' => json_encode($changed, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), 'now' => $this->now(), 'id' => $template['id']],
        );
    }

    /**
     * @param list<FieldData> $fields
     *
     * @return list<FieldData>
     */
    private function rust(array $fields): array
    {
        foreach ($fields as $index => $field) {
            if ('type' === $field['key']) {
                $fields[$index]['options'] = array_values(array_filter($field['options'], static fn (array $option): bool => 'official' !== $option['value']));
            }
        }

        return $this->replaceField($fields, 'rates', $this->choice('rates', 'Рейты', 'Rates', self::RUST_RATES));
    }

    /**
     * Puts $replacement at the place of the field with $key, keeping its position.
     *
     * @param list<FieldData> $fields
     * @param FieldData       $replacement
     *
     * @return list<FieldData>
     */
    private function replaceField(array $fields, string $key, array $replacement): array
    {
        foreach ($fields as $index => $field) {
            if ($key === $field['key']) {
                $fields[$index] = $replacement;
                $fields[$index]['position'] = $field['position'];
            }
        }

        return $fields;
    }

    /**
     * @return list<FieldData>
     */
    private function cs2(): array
    {
        $countries = array_map(
            static fn (string $code): array => [$code, Countries::getName(strtoupper($code), 'ru'), Countries::getName(strtoupper($code), 'en')],
            self::CS2_COUNTRIES,
        );

        return [
            $this->field('ip', 'text', 'Адрес сервера', 'Server address', 10, required: true),
            $this->choice('mode', 'Режим', 'Mode', self::CS2_MODES, 'multi_select', 20),
            $this->choice('country', 'Страна', 'Country', $countries, 'select', 30),
            $this->field('slots', 'number', 'Слоты', 'Slots', 40),
            $this->field('map', 'text', 'Карта', 'Map', 50),
            $this->field('skins', 'boolean', 'Плагин скинов', 'Skins plugin', 60),
            $this->field('vip', 'boolean', 'VIP', 'VIP', 70),
        ];
    }

    /**
     * A filterable choice field; replaceField() keeps the position of the field it replaces.
     *
     * @param list<array{0: string, 1: string, 2: string}> $options value, Russian and English label
     *
     * @return FieldData
     */
    private function choice(string $key, string $labelRu, string $labelEn, array $options, string $type = 'select', int $position = 0): array
    {
        return [
            'key' => $key,
            'type' => $type,
            'label' => ['ru' => $labelRu, 'en' => $labelEn],
            'required' => false,
            'filterable' => true,
            'position' => $position,
            'options' => array_map(static fn (array $option): array => ['value' => $option[0], 'label' => ['ru' => $option[1], 'en' => $option[2]]], $options),
        ];
    }

    /**
     * @return FieldData
     */
    private function field(string $key, string $type, string $labelRu, string $labelEn, int $position, bool $required = false): array
    {
        return [
            'key' => $key,
            'type' => $type,
            'label' => ['ru' => $labelRu, 'en' => $labelEn],
            'required' => $required,
            'filterable' => false,
            'position' => $position,
            'options' => [],
        ];
    }

    /**
     * The value with object keys sorted: a jsonb column does not keep the key order.
     */
    private static function normalized(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        $normalized = array_map(self::normalized(...), $value);
        if (!array_is_list($normalized)) {
            ksort($normalized);
        }

        return $normalized;
    }

    private function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
