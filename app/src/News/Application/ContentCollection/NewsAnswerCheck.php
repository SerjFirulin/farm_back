<?php

declare(strict_types=1);

namespace App\News\Application\ContentCollection;

use App\ContentCollection\Application\Ai\AiJson;
use App\ContentCollection\Application\Ai\AnswerText;
use App\News\Domain\Model\NewsContent;
use App\Shared\Domain\LocalizedText;

/**
 * Checks of the answer of the AI service about a news record before anything is written (T-166, document analyst, 3.4;
 * contract, 5.2, 5.4). The answer is untrusted: it may be wrong or steered by instructions inside the source text,
 * so only an answer that passes every check becomes a news. The first failed check is the result.
 */
final class NewsAnswerCheck
{
    public const string SCHEMA = 'schema';
    public const string SAME_EVENT_UNKNOWN = 'same_event_unknown';
    public const string EMPTY = 'empty';
    public const string LENGTH = 'length';
    public const string MARKUP = 'markup';
    public const string LINK = 'link';
    public const string LANG_RU = 'lang_ru';
    public const string LANG_EN = 'lang_en';
    public const string SAME_TEXT = 'same_text';
    public const string COPY = 'copy_8_words';

    /** Text of a failed check for the reason of the record (contract, 5.4). */
    public const array CHECK_TEXTS = [
        self::SCHEMA => 'ответ не JSON по схеме или обрезан',
        self::SAME_EVENT_UNKNOWN => 'указана новость не из переданного списка',
        self::EMPTY => 'пустой текст новости',
        self::LENGTH => 'длина текста вне допустимых границ',
        self::MARKUP => 'HTML, Markdown или управляющие символы в тексте',
        self::LINK => 'ссылка или адрес почты в тексте',
        self::LANG_RU => 'русский текст написан не по-русски',
        self::LANG_EN => 'английский текст написан не по-английски',
        self::SAME_TEXT => 'тексты RU и EN совпадают',
        self::COPY => '9 и более слов подряд скопированы из источника',
    ];

    public const array KINDS = ['league_announce', 'league_launch', 'league_date_change', 'patch', 'esports', 'event', 'maintenance', 'other'];

    /** Skip reasons of the service; "same_event" also needs the id of the news. */
    public const array SKIP_REASONS = ['not_news', 'hotfix', 'not_official', 'no_event_date', 'same_event', 'uncertain', 'wrong_game'];

    public const int NOTE_MAX_LENGTH = 200;

    /** Field => [min, max] characters, per language. */
    public const array LENGTHS = [
        'title' => [10, 100],
        'short_description' => [20, 300],
        'content' => [200, 2500],
    ];

    private const array KEYS = ['verdict', 'skip_reason', 'same_event_news_id', 'kind', 'ru', 'en', 'league', 'note'];
    private const array TEXT_KEYS = ['title', 'short_description', 'content'];

    private const float MIN_CYRILLIC_SHARE_RU = 0.5;
    private const float MAX_CYRILLIC_SHARE_EN = 0.05;

    /**
     * @param string    $answer     joined text of the answer
     * @param list<int> $recentIds  ids of the news passed to the service in <recent_news>
     * @param string    $sourceText title and text of the source record, for the check of copied words
     * @param bool      $leagueGame the game has a league card: only then the league block is kept
     */
    public static function check(string $answer, array $recentIds, string $sourceText, bool $leagueGame): NewsAnswer
    {
        $data = AiJson::object($answer);

        if (null === $data || !self::hasForm($data)) {
            return NewsAnswer::invalid(self::SCHEMA);
        }

        /** @var string $kind */
        $kind = $data['kind'];
        /** @var string|null $note */
        $note = $data['note'];
        /** @var array<string, mixed>|null $league */
        $league = $leagueGame ? $data['league'] : null;
        $sameEvent = $data['same_event_news_id'];

        if (\is_int($sameEvent)) {
            return \in_array($sameEvent, $recentIds, true)
                ? NewsAnswer::sameEvent($sameEvent, $kind, $league, $note)
                : NewsAnswer::invalid(self::SAME_EVENT_UNKNOWN, $kind, $league, $note);
        }

        if ('skip' === $data['verdict']) {
            /** @var string $reason */
            $reason = $data['skip_reason'];

            return NewsAnswer::skip($reason, $kind, $league, $note);
        }

        /** @var array{ru: array<string, string>, en: array<string, string>} $data */
        $texts = ['ru' => array_map('trim', $data['ru']), 'en' => array_map('trim', $data['en'])];
        $failed = self::failedTextCheck($texts, $sourceText);

        if (null !== $failed) {
            return NewsAnswer::invalid($failed, $kind, $league, $note);
        }

        return NewsAnswer::publish(
            new NewsContent(
                new LocalizedText(['ru' => $texts['ru']['title'], 'en' => $texts['en']['title']]),
                new LocalizedText(['ru' => $texts['ru']['short_description'], 'en' => $texts['en']['short_description']]),
                new LocalizedText(['ru' => $texts['ru']['content'], 'en' => $texts['en']['content']]),
            ),
            $kind,
            $league,
            $note,
        );
    }

    /**
     * Every key of the schema, nothing else, the values of the lists; texts only with "publish", a reason only with "skip".
     *
     * @param array<string, mixed> $data
     */
    private static function hasForm(array $data): bool
    {
        if (!AiJson::hasExactKeys($data, self::KEYS)) {
            return false;
        }

        $sameEvent = $data['same_event_news_id'];
        $note = $data['note'];

        $common = \in_array($data['kind'], self::KINDS, true)
            && (null === $sameEvent || (\is_int($sameEvent) && $sameEvent > 0))
            && (null === $note || (\is_string($note) && mb_strlen($note) <= self::NOTE_MAX_LENGTH))
            && (null === $data['league'] || AiJson::isObject($data['league']));

        if (!$common) {
            return false;
        }

        return match ($data['verdict']) {
            'publish' => null === $data['skip_reason'] && self::isTexts($data['ru']) && self::isTexts($data['en']),
            'skip' => \in_array($data['skip_reason'], self::SKIP_REASONS, true)
                && ('same_event' !== $data['skip_reason'] || null !== $sameEvent)
                && null === $data['ru'] && null === $data['en'],
            default => false,
        };
    }

    private static function isTexts(mixed $value): bool
    {
        if (!AiJson::isObject($value)) {
            return false;
        }

        /** @var array<string, mixed> $value */
        if (!AiJson::hasExactKeys($value, self::TEXT_KEYS)) {
            return false;
        }

        foreach ($value as $text) {
            if (!\is_string($text)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{ru: array<string, string>, en: array<string, string>} $texts trimmed
     */
    private static function failedTextCheck(array $texts, string $sourceText): ?string
    {
        $all = [...array_values($texts['ru']), ...array_values($texts['en'])];

        foreach ($all as $text) {
            if ('' === $text) {
                return self::EMPTY;
            }
        }

        foreach ($texts as $language) {
            foreach (self::LENGTHS as $field => [$min, $max]) {
                $length = mb_strlen($language[$field]);

                if ($length < $min || $length > $max) {
                    return self::LENGTH;
                }
            }
        }

        foreach ($all as $text) {
            if (AnswerText::hasMarkup($text)) {
                return self::MARKUP;
            }
        }

        foreach ($all as $text) {
            if (AnswerText::hasLink($text)) {
                return self::LINK;
            }
        }

        if ((AnswerText::cyrillicShare($texts['ru']['content']) ?? 0.0) < self::MIN_CYRILLIC_SHARE_RU || !AnswerText::hasCyrillicWord($texts['ru']['title'], 3)) {
            return self::LANG_RU;
        }

        if ((AnswerText::cyrillicShare(implode(' ', $texts['en'])) ?? 1.0) > self::MAX_CYRILLIC_SHARE_EN) {
            return self::LANG_EN;
        }

        if (mb_strtolower($texts['ru']['content']) === mb_strtolower($texts['en']['content']) || mb_strtolower($texts['ru']['title']) === mb_strtolower($texts['en']['title'])) {
            return self::SAME_TEXT;
        }

        foreach ($all as $text) {
            if (AnswerText::copiesSource($text, $sourceText)) {
                return self::COPY;
            }
        }

        return null;
    }
}
