<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Shared\Domain\LocalizedText;

/**
 * Checks the decoded file of "app:season-card:update": {"cards": [{game, group, opening_date, opening_time, description?}]}.
 * The rules of the date, the time and the description are those of app:import:season-cards. Collects every error with the number of the card.
 */
final readonly class SeasonCardChangesParser
{
    private const int DESCRIPTION_MAX_LENGTH = 10000;
    private const array FIELDS = ['game', 'group', 'opening_date', 'opening_time', 'description'];

    /**
     * @return array{changes: list<SeasonCardChange>, errors: list<string>}
     */
    public function parse(mixed $decoded): array
    {
        if (!\is_array($decoded) || !\is_array($decoded['cards'] ?? null) || !array_is_list($decoded['cards']) || [] === $decoded['cards']) {
            return ['changes' => [], 'errors' => ['File: the root must be an object with a non-empty "cards" list.']];
        }

        $changes = [];
        $errors = [];
        $cards = [];

        foreach ($decoded['cards'] as $index => $record) {
            $number = $index + 1;

            if (!\is_array($record)) {
                $errors[] = \sprintf('Card %d: must be an object.', $number);

                continue;
            }

            $recordErrors = [];
            $change = $this->change($record, $recordErrors);
            $label = \sprintf('Card %d', $number);

            if (null !== $change) {
                $label = \sprintf('Card %d (%s, %s)', $number, $change->gameSlug, $change->groupCode);
                $card = $change->gameSlug.'/'.$change->groupCode;

                if (isset($cards[$card])) {
                    $recordErrors[] = \sprintf('the card is already changed by card %d', $cards[$card]);
                }

                $cards[$card] ??= $number;
            }

            foreach ($recordErrors as $error) {
                $errors[] = \sprintf('%s: %s.', $label, $error);
            }

            if (null !== $change && [] === $recordErrors) {
                $changes[] = $change;
            }
        }

        return ['changes' => [] === $errors ? $changes : [], 'errors' => $errors];
    }

    /**
     * @param array<array-key, mixed> $record
     * @param list<string>            $errors
     */
    private function change(array $record, array &$errors): ?SeasonCardChange
    {
        foreach (array_keys($record) as $field) {
            if (!\in_array($field, self::FIELDS, true)) {
                $errors[] = \sprintf('unknown field "%s": only %s are accepted, the name, the link and the placement are never changed', $field, implode(', ', self::FIELDS));
            }
        }

        $game = $record['game'] ?? null;
        if (!\is_string($game) || 1 !== preg_match(Game::SLUG_PATTERN, $game)) {
            $errors[] = 'game must be the slug of a game';
        }

        $group = $record['group'] ?? null;
        if (!\is_string($group) || 1 !== preg_match(ServerGroup::CODE_PATTERN, $group)) {
            $errors[] = 'group must be the code of a group: lowercase latin letters, digits and "_"';
        }

        $date = $this->moment($record['opening_date'] ?? null, 'Y-m-d', 'opening_date', $errors);
        $time = $this->moment($record['opening_time'] ?? null, 'H:i', 'opening_time', $errors);
        $description = $this->description($record['description'] ?? null, $errors);

        if ([] !== $errors || !\is_string($game) || !\is_string($group) || null === $date || null === $time) {
            return null;
        }

        return new SeasonCardChange($game, $group, $date, $time, $description);
    }

    /**
     * @param list<string> $errors
     */
    private function moment(mixed $value, string $format, string $field, array &$errors): ?string
    {
        $moment = \is_string($value) ? \DateTimeImmutable::createFromFormat('!'.$format, $value) : false;

        if (false === $moment || $moment->format($format) !== $value) {
            $errors[] = \sprintf('%s is required in the format %s', $field, $format);

            return null;
        }

        return $value;
    }

    /**
     * A pair [ru, en] of non-empty strings; null keeps the current description.
     *
     * @param list<string> $errors
     */
    private function description(mixed $pair, array &$errors): ?LocalizedText
    {
        if (null === $pair) {
            return null;
        }

        if (!\is_array($pair) || !array_is_list($pair) || 2 !== \count($pair) || !\is_string($pair[0]) || !\is_string($pair[1]) || '' === trim($pair[0]) || '' === trim($pair[1])) {
            $errors[] = 'description must be a pair ["ru", "en"] of non-empty texts';

            return null;
        }

        $text = new LocalizedText(['ru' => $pair[0], 'en' => $pair[1]]);

        foreach ($text->toArray() as $language => $value) {
            if (mb_strlen($value) > self::DESCRIPTION_MAX_LENGTH) {
                $errors[] = \sprintf('description in "%s" is longer than %d characters', $language, self::DESCRIPTION_MAX_LENGTH);

                return null;
            }
        }

        return $text;
    }
}
