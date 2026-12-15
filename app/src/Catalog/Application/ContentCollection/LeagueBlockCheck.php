<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Application\Ai\AiJson;
use App\ContentCollection\Application\Ai\AnswerText;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;

/**
 * Checks of the league block of an answer of the AI service before a card is changed (T-166, document analyst, 4.4;
 * contract, 5.3, 5.4). The block is untrusted: it may be wrong or steered by instructions inside the source text, so the
 * date and the time count only when the quote is word for word in the record and names them and their time zone; the
 * time is converted to Moscow time by the code. The first failed check is the result.
 */
final class LeagueBlockCheck
{
    public const string SCHEMA = 'schema';
    public const string LEAGUE_SCHEMA = 'league_schema';
    public const string START_FORMAT = 'start_format';
    public const string QUOTE_NOT_FOUND = 'quote_not_found';
    public const string QUOTE_MISMATCH = 'quote_mismatch';
    public const string TIMEZONE_MISMATCH = 'timezone_mismatch';
    public const string START_RANGE = 'start_range';
    public const string EARLIER_LEAGUE = 'earlier_league';
    public const string DESCRIPTION = 'description';

    /** Text of a failed check for the reason of the record (contract, 5.4). */
    public const array CHECK_TEXTS = [
        self::SCHEMA => 'ответ не JSON по схеме или обрезан',
        self::LEAGUE_SCHEMA => 'блок лиги не по схеме',
        self::START_FORMAT => 'неверная дата, время или часовой пояс',
        self::QUOTE_NOT_FOUND => 'цитаты с датой нет в тексте записи',
        self::QUOTE_MISMATCH => 'дата или время не совпадают с цитатой',
        self::TIMEZONE_MISMATCH => 'часовой пояс не подтверждён текстом записи',
        self::START_RANGE => 'дата старта вне допустимого диапазона',
        self::EARLIER_LEAGUE => 'новая лига раньше текущей в карточке',
        self::DESCRIPTION => 'описание карточки не прошло проверку: длина, первая строка, ссылки, разметка',
    ];

    /** Time zones the block may name, with the designations the record must have near the quote (document analyst, 4.4). */
    public const array TIMEZONES = [
        'America/Los_Angeles' => '/(?<!\p{L})(?:PT|PST|PDT|(?i:pacific))(?!\p{L})/u',
        'America/New_York' => '/(?<!\p{L})(?:ET|EST|EDT)(?!\p{L})/u',
        'Europe/Berlin' => '/(?<!\p{L})(?:CET|CEST)(?!\p{L})/u',
        'Europe/Moscow' => '/(?<!\p{L})(?i:мск|msk|moscow)(?!\p{L})/u',
        'UTC' => '/(?<!\p{L})(?:UTC|GMT)(?!\p{L})(?!\s*[+\-−]\s*\d)/u',
        'Pacific/Auckland' => '/(?<!\p{L})(?:NZT|NZST|NZDT)(?!\p{L})/u',
        'Asia/Singapore' => '/(?<!\p{L})SGT(?!\p{L})/u',
    ];

    public const int NAME_MAX_LENGTH = 100;
    public const int QUOTE_MIN_LENGTH = 10;
    public const int QUOTE_MAX_LENGTH = 200;
    /** Characters of the record on each side of the quote where its time zone may stand. */
    public const int ZONE_CONTEXT = 100;
    public const int START_DAYS_BEFORE_RECORD = 3;
    public const int START_DAYS_AFTER_RECORD = 180;
    public const int DESCRIPTION_MIN_LENGTH = 200;
    public const int DESCRIPTION_MAX_LENGTH = 1500;
    public const string DESCRIPTION_MARK = '🔥';

    private const array ANSWER_KEYS = ['league', 'note'];
    private const array BLOCK_KEYS = ['event', 'name', 'start', 'card_description'];
    private const array START_KEYS = ['date', 'time', 'timezone', 'quote'];
    private const array DESCRIPTION_KEYS = ['ru', 'en'];
    private const int NOTE_MAX_LENGTH = 200;

    /** Month => names in English (full and short) and stems in Russian. */
    private const array MONTHS = [
        1 => ['january|jan', 'январ'], 2 => ['february|feb', 'феврал'], 3 => ['march|mar', 'март'], 4 => ['april|apr', 'апрел'],
        5 => ['may', 'ма[йяе]'], 6 => ['june|jun', 'июн'], 7 => ['july|jul', 'июл'], 8 => ['august|aug', 'август'],
        9 => ['september|sept|sep', 'сентябр'], 10 => ['october|oct', 'октябр'], 11 => ['november|nov', 'ноябр'], 12 => ['december|dec', 'декабр'],
    ];

    private const string LINK = '~(?:https?://|www\.|t\.me/)[^\s<>"\'«»]+|[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+~iu';

    /**
     * The answer to "task: league": {"league": object|null, "note": string|null}.
     *
     * @param string             $sourceText  title and text of the source record
     * @param \DateTimeImmutable $publishedAt publication time of the record at the source
     */
    public static function answer(string $text, string $sourceText, \DateTimeImmutable $publishedAt): LeagueAnswer
    {
        $data = AiJson::object($text);

        if (null === $data || !AiJson::hasExactKeys($data, self::ANSWER_KEYS)) {
            return LeagueAnswer::invalid(self::SCHEMA);
        }

        $note = $data['note'];

        if (null !== $note && (!\is_string($note) || mb_strlen($note) > self::NOTE_MAX_LENGTH)) {
            return LeagueAnswer::invalid(self::SCHEMA);
        }

        return self::block($data['league'], $sourceText, $publishedAt, $note);
    }

    /**
     * The league block as received, from an answer about a news or about the league: null means the record is not
     * about a league with a start.
     */
    public static function block(mixed $block, string $sourceText, \DateTimeImmutable $publishedAt, ?string $note = null): LeagueAnswer
    {
        if (null === $block) {
            return LeagueAnswer::valid(LeagueBlock::none(), $note);
        }

        if (!AiJson::isObject($block) || !AiJson::hasExactKeys($block, self::BLOCK_KEYS)
            || !\in_array($block['event'], LeagueBlock::EVENTS, true)
            || !self::isName($block['name'], $block['event'])
            || !self::isStrings($block['start'], self::START_KEYS)
            || !self::isStrings($block['card_description'], self::DESCRIPTION_KEYS)) {
            return LeagueAnswer::invalid(self::LEAGUE_SCHEMA, $note);
        }

        /** @var string $event */
        $event = $block['event'];
        /** @var string|null $name */
        $name = $block['name'];
        /** @var array{ru: string, en: string}|null $description */
        $description = $block['card_description'];
        /** @var array{date: string, time: string, timezone: string, quote: string}|null $start */
        $start = $block['start'];

        if (LeagueBlock::NONE === $event || null === $start) {
            return LeagueAnswer::valid(new LeagueBlock($event, $name, null, $description), $note);
        }

        $checked = self::start($start, $sourceText, $publishedAt);

        if (\is_string($checked)) {
            return LeagueAnswer::invalid($checked, $note);
        }

        return LeagueAnswer::valid(new LeagueBlock($event, $name, $checked, $description), $note);
    }

    /**
     * Whether the name of the block is the league of the card: the first line of its description in either language
     * names it. A card without a description has no league.
     */
    public static function namesLeagueOf(string $name, ?LocalizedText $cardDescription): bool
    {
        $needle = self::collapse($name);

        foreach ([Locale::Ru, Locale::En] as $locale) {
            $firstLine = self::firstLine($cardDescription?->in($locale) ?? '');

            if ('' !== $needle && false !== mb_stripos(self::collapse($firstLine), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The description of a new league (document analyst, 4.4 "description"): both languages 200–1500 characters, the
     * first line starts with 🔥 and names the league, no HTML or Markdown, exactly the links of the old description in the
     * same language (the lines of the business stay, no new link appears), at most 8 words in a row of the record.
     */
    public static function descriptionPasses(LeagueBlock $block, ?LocalizedText $oldDescription, string $sourceText): bool
    {
        if (null === $block->cardDescription || null === $block->name) {
            return false;
        }

        foreach (['ru' => Locale::Ru, 'en' => Locale::En] as $language => $locale) {
            $text = trim($block->cardDescription[$language]);
            $length = mb_strlen($text);
            $firstLine = self::firstLine($text);

            if ($length < self::DESCRIPTION_MIN_LENGTH || $length > self::DESCRIPTION_MAX_LENGTH
                || !str_starts_with($firstLine, self::DESCRIPTION_MARK)
                || !self::namesLeague($firstLine, $block->name, Locale::Ru === $locale)
                || AnswerText::hasMarkup($text)
                || self::links($text) !== self::links($oldDescription?->in($locale) ?? '')
                || AnswerText::hasLink((string) preg_replace(self::LINK, ' ', $text))
                || AnswerText::copiesSource($text, $sourceText)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{date: string, time: string, timezone: string, quote: string} $start
     *
     * @return LeagueStart|string the start or the code of the failed check
     */
    private static function start(array $start, string $sourceText, \DateTimeImmutable $publishedAt): LeagueStart|string
    {
        $date = $start['date'];
        $time = $start['time'];

        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $day)
            || !checkdate((int) $day[2], (int) $day[3], (int) $day[1])
            || 1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)
            || !\array_key_exists($start['timezone'], self::TIMEZONES)) {
            return self::START_FORMAT;
        }

        $quote = self::collapse($start['quote']);
        $source = self::collapse($sourceText);
        $quoteLength = mb_strlen($quote);
        $position = $quoteLength < self::QUOTE_MIN_LENGTH || $quoteLength > self::QUOTE_MAX_LENGTH ? false : mb_stripos($source, $quote);

        if (false === $position) {
            return self::QUOTE_NOT_FOUND;
        }

        if (!self::quoteNamesStart($quote, (int) $day[2], (int) $day[3], (int) substr($time, 0, 2))) {
            return self::QUOTE_MISMATCH;
        }

        $contextStart = max(0, $position - self::ZONE_CONTEXT);
        $context = mb_substr($source, $contextStart, $position - $contextStart + $quoteLength + self::ZONE_CONTEXT);

        if (1 !== preg_match(self::TIMEZONES[$start['timezone']], $context)) {
            return self::TIMEZONE_MISMATCH;
        }

        $moment = new \DateTimeImmutable($date.' '.$time, new \DateTimeZone($start['timezone']));
        $earliest = $publishedAt->sub(new \DateInterval(\sprintf('P%dD', self::START_DAYS_BEFORE_RECORD)));
        $latest = $publishedAt->add(new \DateInterval(\sprintf('P%dD', self::START_DAYS_AFTER_RECORD)));

        if ($moment < $earliest || $moment > $latest) {
            return self::START_RANGE;
        }

        return new LeagueStart($date, $time, $start['timezone'], $start['quote'], $moment);
    }

    /**
     * The quote has the day, the month (a name in English or Russian, or a number within a date) and the hour (24 h, or
     * 12 h with a.m./p.m. of the same half of the day).
     */
    private static function quoteNamesStart(string $quote, int $month, int $day, int $hour): bool
    {
        [$english, $russian] = self::MONTHS[$month];
        $monthName = \sprintf('/(?<!\p{L})(?:(?:%s)\.?(?!\p{L})|%s\p{L}*)/iu', $english, $russian);
        $monthNumber = \sprintf('~(?<!\d)(?:0?%2$d[./-]0?%1$d|0?%1$d[./-]0?%2$d|\d{4}-0?%1$d-0?%2$d)(?!\d)~', $month, $day);
        $hours12 = 0 === $hour % 12 ? 12 : $hour % 12;
        $hour24 = \sprintf('/(?<!\d)0?%d[:.][0-5]\d(?!\d)/', $hour);
        $hour12 = \sprintf('/(?<!\d)%d(?:[:.][0-5]\d)?\s*%s\.?\s?m\.?(?!\p{L})/iu', $hours12, $hour < 12 ? 'a' : 'p');

        return 1 === preg_match(\sprintf('/(?<!\d)0?%d(?!\d)/', $day), $quote)
            && (1 === preg_match($monthName, $quote) || 1 === preg_match($monthNumber, $quote))
            && (1 === preg_match($hour24, $quote) || 1 === preg_match($hour12, $quote));
    }

    /**
     * The first line names the league in the original. A Russian line may translate a numbered name ("Season 17" →
     * "Сезон 17", as the cards of Diablo IV and Last Epoch do): then every number of the name is enough.
     */
    private static function namesLeague(string $firstLine, string $name, bool $translated): bool
    {
        $line = self::collapse($firstLine);

        if (false !== mb_stripos($line, self::collapse($name))) {
            return true;
        }

        preg_match_all('/\d+(?:\.\d+)*/', $name, $numbers);

        if (!$translated || [] === $numbers[0]) {
            return false;
        }

        foreach ($numbers[0] as $number) {
            if (1 !== preg_match('/(?<![\d.])'.preg_quote($number, '/').'(?![\d.]*\d)/', $line)) {
                return false;
            }
        }

        return true;
    }

    private static function isName(mixed $name, mixed $event): bool
    {
        if (null === $name) {
            return LeagueBlock::NONE === $event;
        }

        return \is_string($name)
            && '' !== trim($name)
            && mb_strlen($name) <= self::NAME_MAX_LENGTH
            && !AnswerText::hasMarkup($name)
            && !AnswerText::hasLink($name);
    }

    /**
     * Null or an object with exactly these keys, every value a string.
     *
     * @param list<string> $keys
     */
    private static function isStrings(mixed $value, array $keys): bool
    {
        if (null === $value) {
            return true;
        }

        if (!AiJson::isObject($value) || !AiJson::hasExactKeys($value, $keys)) {
            return false;
        }

        foreach ($value as $item) {
            if (!\is_string($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string> links and e-mail addresses of a text, without the punctuation after them, sorted, unique
     */
    private static function links(string $text): array
    {
        preg_match_all(self::LINK, $text, $matches);
        $links = array_values(array_unique(array_map(static fn (string $link): string => rtrim($link, '.,;:!?)]'), $matches[0])));
        sort($links);

        return $links;
    }

    private static function firstLine(string $text): string
    {
        return explode("\n", str_replace("\r", '', trim($text)), 2)[0];
    }

    private static function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
