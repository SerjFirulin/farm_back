<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

use App\Catalog\Application\Import\LogoFileException;
use App\Catalog\Application\Import\LogoFileReader;
use App\Catalog\Application\Import\LogoSpec;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerProfile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Reads the data file of the season cards (app/data/games/season-cards.json). Texts are pairs [ru, en]; opening_date
 * (Y-m-d) and opening_time (H:i) are in Moscow time, as everywhere in the catalog.
 *
 * The optional "logo" is the picture of the card: a plain file name in the "season-cards" directory next to the file,
 * checked as a game logo.
 *
 * @phpstan-type CardData array{game: string, group: array{code: string, title: mixed}, name: string, url: string, description: mixed, opening_date: string, opening_time: string, logo?: mixed}
 */
final readonly class SeasonCardsDataLoader
{
    private const string LOGO_DIRECTORY = 'season-cards';

    private const int NAME_MAX_LENGTH = 255;
    private const int URL_MAX_LENGTH = 2048;
    private const int DESCRIPTION_MAX_LENGTH = 10000;

    public function __construct(
        private LogoFileReader $logos,
    ) {
    }

    /**
     * @return list<SeasonCardSpec>
     *
     * @throws SeasonCardsDataException
     */
    public function load(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new SeasonCardsDataException(\sprintf('Data file "%s" does not exist.', $file));
        }

        try {
            /** @var array{cards: list<CardData>} $data */
            $data = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
            $logoDirectory = \dirname($file).'/'.self::LOGO_DIRECTORY;
            $specs = array_map(fn (array $card): SeasonCardSpec => $this->card($card, $logoDirectory), $data['cards']);
        } catch (\JsonException|\InvalidArgumentException|\TypeError|\ErrorException|DomainRuleViolation $e) {
            throw new SeasonCardsDataException('The data file is wrong: '.$e->getMessage(), 0, $e);
        }

        $slugs = array_map(static fn (SeasonCardSpec $spec): string => $spec->gameSlug, $specs);
        if ([] === $specs || \count($slugs) !== \count(array_unique($slugs))) {
            throw new SeasonCardsDataException('The data file must have cards of different games.');
        }

        return $specs;
    }

    /**
     * @param CardData $card
     */
    private function card(array $card, string $logoDirectory): SeasonCardSpec
    {
        $slug = $card['game'];
        if (1 !== preg_match(Game::SLUG_PATTERN, $slug)) {
            throw new SeasonCardsDataException(\sprintf('Game "%s": the slug is wrong.', $slug));
        }

        $code = $card['group']['code'];
        if (1 !== preg_match(ServerGroup::CODE_PATTERN, $code)) {
            throw new SeasonCardsDataException(\sprintf('Game "%s": group code "%s" must be lowercase latin letters, digits and "_".', $slug, $code));
        }

        $name = $card['name'];
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new SeasonCardsDataException(\sprintf('Game "%s": name is longer than %d characters.', $slug, self::NAME_MAX_LENGTH));
        }

        $url = $card['url'];
        if (1 !== preg_match('~^https?://[^\s/]+~i', $url) || mb_strlen($url) > self::URL_MAX_LENGTH) {
            throw new SeasonCardsDataException(\sprintf('Game "%s": url must be an absolute http(s) address.', $slug));
        }

        return new SeasonCardSpec(
            $slug,
            $code,
            $this->text($card['group']['title'], self::NAME_MAX_LENGTH, 'group.title of '.$slug),
            new ServerProfile(
                $name,
                $url,
                $this->text($card['description'], self::DESCRIPTION_MAX_LENGTH, 'description of '.$slug),
                0,
                0,
                null,
                $this->moment('!Y-m-d', $card['opening_date'], 'opening_date of '.$slug),
                $this->moment('!H:i', $card['opening_time'], 'opening_time of '.$slug),
            ),
            \array_key_exists('logo', $card) ? $this->logo($card['logo'], $slug, $logoDirectory) : null,
        );
    }

    private function logo(mixed $name, string $slug, string $directory): LogoSpec
    {
        try {
            return $this->logos->read($directory, $name, \sprintf('the season card of "%s"', $slug), $slug.'-season.png');
        } catch (LogoFileException $e) {
            throw new SeasonCardsDataException($e->getMessage(), 0, $e);
        }
    }

    private function moment(string $format, string $value, string $what): \DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat($format, $value);
        if (false === $moment || $moment->format(ltrim($format, '!')) !== $value) {
            throw new SeasonCardsDataException(\sprintf('%s must have the format %s.', ucfirst($what), ltrim($format, '!')));
        }

        return $moment;
    }

    /**
     * A pair [ru, en] of non-empty strings; both languages are required.
     */
    private function text(mixed $pair, int $maxLength, string $what): LocalizedText
    {
        if (!\is_array($pair) || !array_is_list($pair) || 2 !== \count($pair) || !\is_string($pair[0]) || !\is_string($pair[1])) {
            throw new SeasonCardsDataException(\sprintf('%s must be a pair ["ru", "en"].', ucfirst($what)));
        }

        $text = new LocalizedText(['ru' => $pair[0], 'en' => $pair[1]]);
        foreach ($text->toArray() as $language => $value) {
            if (mb_strlen($value) > $maxLength) {
                throw new SeasonCardsDataException(\sprintf('%s in "%s" is longer than %d characters.', ucfirst($what), $language, $maxLength));
            }
        }

        return $text;
    }
}
