<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeOption;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Cms\Application\Public\GameDescriptions;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Reads the data file of the games (see app/data/games/games.json, format in the T-118 contract). Texts are pairs [ru, en],
 * options are [value, ru, en]; positions of the fields and groups follow the order in the file in steps of 10 and 1.
 *
 * Logos are taken only from the "logos" directory next to the file, by a plain file name.
 *
 * @phpstan-type TextPair array{0: string, 1: string}
 * @phpstan-type FieldData array{key: string, type: string, label: TextPair, required?: bool, filterable?: bool, options?: list<array{0: string, 1: string, 2: string}>}
 * @phpstan-type GroupData array{code: string, title: TextPair, sort: string, limit: int|null}
 */
final readonly class GamesDataLoader
{
    /** Games whose characteristic templates must never come from this import. */
    public const array PROTECTED_SLUGS = ['lineage-2', 'poe2'];

    public const int DESCRIPTION_MIN_LENGTH = 400;
    public const int DESCRIPTION_MAX_LENGTH = 1000;

    private const string LOGO_NAME_PATTERN = '/^[a-z0-9][a-z0-9-]*\.(png|jpg|jpeg|webp)$/D';
    private const array LOGO_TYPES = [
        \IMAGETYPE_PNG => ['image/png', ['png']],
        \IMAGETYPE_JPEG => ['image/jpeg', ['jpg', 'jpeg']],
        \IMAGETYPE_WEBP => ['image/webp', ['webp']],
    ];
    private const int LOGO_MAX_BYTES = 5 * 1024 * 1024;
    private const int LOGO_MIN_SIDE = 128;
    private const int LOGO_MAX_SIDE = 1024;
    private const int SHORT_TEXT_MAX_LENGTH = 255;
    private const int LONG_TEXT_MAX_LENGTH = 500;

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
            /** @var array{groups: list<GroupData>, games: list<array<string, mixed>>} $data */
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
     * @param array<string, mixed> $game
     * @param list<GroupSpec>      $groups
     */
    private function game(array $game, array $groups, string $logoDirectory): GameSpec
    {
        $slug = $game['slug'] ?? null;
        if (!\is_string($slug) || 1 !== preg_match(Game::SLUG_PATTERN, $slug) || mb_strlen($slug) > 100) {
            throw new GamesDataException('Every game needs a slug of latin letters, digits and single hyphens, up to 100 characters.');
        }

        $position = $game['position'] ?? null;
        if (!\is_int($position) || $position < 0) {
            throw new GamesDataException(\sprintf('Game "%s": position must be an integer from 0.', $slug));
        }

        $template = $game['template'] ?? null;
        if (null !== $template && \in_array($slug, self::PROTECTED_SLUGS, true)) {
            throw new GamesDataException(\sprintf('Game "%s": its template must not be changed by this import.', $slug));
        }

        $templateName = null;
        $fields = [];
        if (null !== $template) {
            /** @var array{name: string, fields: list<FieldData>} $template */
            $templateName = $template['name'];
            $fields = $this->fields($template['fields']);
        }

        $description = $game['description'] ?? null;
        if (null !== $description && mb_strlen(GameDescriptions::blockCode($slug)) > 64) {
            throw new GamesDataException(\sprintf('Game "%s": the slug is too long for a description block.', $slug));
        }

        $seo = $game['seo'] ?? null;

        return new GameSpec(
            $slug,
            $this->text($game['name'] ?? null, 100, 'name of '.$slug),
            $position,
            $this->logo($game['logo'] ?? null, $slug, $logoDirectory),
            $templateName,
            $fields,
            null === $template ? [] : $groups,
            null === $seo ? null : $this->seo($seo, $slug),
            null === $description ? null : $this->description($description, $slug),
        );
    }

    /**
     * @param list<FieldData> $items
     *
     * @return list<AttributeField>
     */
    private function fields(array $items): array
    {
        $fields = [];
        foreach ($items as $index => $field) {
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

        return $fields;
    }

    private function logo(mixed $name, string $slug, string $directory): LogoSpec
    {
        if (!\is_string($name) || 1 !== preg_match(self::LOGO_NAME_PATTERN, $name)) {
            throw new GamesDataException(\sprintf('Game "%s": logo must be a file name like "%s.png" (png, jpg, jpeg or webp), without directories.', $slug, $slug));
        }

        $path = $directory.'/'.$name;
        if (!is_file($path)) {
            throw new GamesDataException(\sprintf('Logo file "%s" of the game "%s" does not exist.', $path, $slug));
        }

        $size = filesize($path);
        $image = @getimagesize($path);
        if (false === $size || false === $image || !\array_key_exists($image[2], self::LOGO_TYPES)) {
            throw new GamesDataException(\sprintf('Logo "%s" of the game "%s" is not a PNG, JPEG or WebP image.', $name, $slug));
        }

        [$mimeType, $extensions] = self::LOGO_TYPES[$image[2]];
        if (!\in_array(pathinfo($name, \PATHINFO_EXTENSION), $extensions, true)) {
            throw new GamesDataException(\sprintf('Logo "%s" of the game "%s": the extension does not match the image type %s.', $name, $slug, $mimeType));
        }

        [$width, $height] = $image;
        if ($size > self::LOGO_MAX_BYTES || $width !== $height || $width < self::LOGO_MIN_SIDE || $width > self::LOGO_MAX_SIDE) {
            throw new GamesDataException(\sprintf('Logo "%s" of the game "%s" must be a square of %d-%d px and up to 5 MB; it is %dx%d px, %d bytes.', $name, $slug, self::LOGO_MIN_SIDE, self::LOGO_MAX_SIDE, $width, $height, $size));
        }

        return new LogoSpec($path, $mimeType, $size, $width, $height);
    }

    private function seo(mixed $seo, string $slug): GameSeoSpec
    {
        if (!\is_array($seo)) {
            throw new GamesDataException(\sprintf('Game "%s": seo must be an object.', $slug));
        }

        $keywords = $seo['keywords'] ?? null;
        $h1 = $seo['h1'] ?? null;

        return new GameSeoSpec(
            $this->text($seo['title'] ?? null, self::SHORT_TEXT_MAX_LENGTH, 'seo.title of '.$slug),
            $this->text($seo['description'] ?? null, self::LONG_TEXT_MAX_LENGTH, 'seo.description of '.$slug),
            null === $keywords ? null : $this->text($keywords, self::LONG_TEXT_MAX_LENGTH, 'seo.keywords of '.$slug),
            null === $h1 ? null : $this->text($h1, self::SHORT_TEXT_MAX_LENGTH, 'seo.h1 of '.$slug),
        );
    }

    private function description(mixed $description, string $slug): GameDescriptionSpec
    {
        if (!\is_array($description)) {
            throw new GamesDataException(\sprintf('Game "%s": description must be an object.', $slug));
        }

        $content = $this->text($description['content'] ?? null, self::DESCRIPTION_MAX_LENGTH, 'description.content of '.$slug);
        foreach ($content->toArray() as $language => $text) {
            $length = mb_strlen($text);
            if ($length < self::DESCRIPTION_MIN_LENGTH) {
                throw new GamesDataException(\sprintf('Game "%s": description.content in "%s" must be %d-%d characters, it is %d.', $slug, $language, self::DESCRIPTION_MIN_LENGTH, self::DESCRIPTION_MAX_LENGTH, $length));
            }

            // The site shows text with tags as HTML; a description is plain text.
            if (1 === preg_match('/<[a-z][\s\S]*>/i', $text)) {
                throw new GamesDataException(\sprintf('Game "%s": description.content in "%s" must be plain text without HTML.', $slug, $language));
            }
        }

        $title = $description['title'] ?? null;

        return new GameDescriptionSpec(
            null === $title ? null : $this->text($title, self::SHORT_TEXT_MAX_LENGTH, 'description.title of '.$slug),
            $content,
        );
    }

    /**
     * A pair [ru, en] of non-empty strings; both languages are required.
     */
    private function text(mixed $pair, int $maxLength = self::SHORT_TEXT_MAX_LENGTH, string $what = 'text'): LocalizedText
    {
        if (!\is_array($pair) || !array_is_list($pair) || 2 !== \count($pair) || !\is_string($pair[0]) || !\is_string($pair[1])) {
            throw new GamesDataException(\sprintf('%s must be a pair ["ru", "en"].', ucfirst($what)));
        }

        $text = new LocalizedText(['ru' => $pair[0], 'en' => $pair[1]]);
        foreach ($text->toArray() as $language => $value) {
            if (mb_strlen($value) > $maxLength) {
                throw new GamesDataException(\sprintf('%s in "%s" is longer than %d characters.', ucfirst($what), $language, $maxLength));
            }
        }

        return $text;
    }
}
