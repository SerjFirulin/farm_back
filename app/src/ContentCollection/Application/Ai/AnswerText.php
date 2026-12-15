<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * Checks of texts written by the AI service before they reach the site (T-166, document analyst, 3.4, 4.4).
 * The site shows such texts with RichText, which renders tags as HTML, so the checks are on the code, not on the words
 * of the request.
 */
final class AnswerText
{
    /** CONTENT-RULES 3.7: at most 8 words in a row may match the source. */
    public const int MAX_COPIED_WORDS = 8;

    /**
     * HTML (a tag sign or a character reference), Markdown (a heading, "**", "`", "[text](address)") or a control or invisible
     * formatting character; a line break is allowed.
     */
    public static function hasMarkup(string $text): bool
    {
        return 1 === preg_match('/[<>`]|\*\*|^[ \t]*#|\[[^\]\n]*\]\([^)\n]*\)|&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);|[^\P{Cc}\n]|\p{Cf}/imu', $text);
    }

    /**
     * An address of a site or an e-mail address: the link to the source is shown from the address of the news.
     */
    public static function hasLink(string $text): bool
    {
        return 1 === preg_match('~http|www\.|t\.me/|[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+~iu', $text);
    }

    /**
     * Share of Cyrillic letters among all letters; null when the text has no letters.
     */
    public static function cyrillicShare(string $text): ?float
    {
        $letters = preg_match_all('/\p{L}/u', $text);
        $cyrillic = preg_match_all('/\p{Cyrillic}/u', $text);

        return 0 === $letters ? null : $cyrillic / $letters;
    }

    public static function hasCyrillicWord(string $text, int $minLetters): bool
    {
        return 1 === preg_match(\sprintf('/(?<!\p{L})\p{Cyrillic}{%d,}/u', $minLetters), $text);
    }

    /**
     * Whether the text has more than MAX_COPIED_WORDS words in a row of the source, ignoring case and punctuation.
     */
    public static function copiesSource(string $text, string $source): bool
    {
        $length = self::MAX_COPIED_WORDS + 1;
        $sourceWords = self::words($source);
        $sequences = [];

        for ($start = 0, $last = \count($sourceWords) - $length; $start <= $last; ++$start) {
            $sequences[implode(' ', \array_slice($sourceWords, $start, $length))] = true;
        }

        if ([] === $sequences) {
            return false;
        }

        $words = self::words($text);

        for ($start = 0, $last = \count($words) - $length; $start <= $last; ++$start) {
            if (isset($sequences[implode(' ', \array_slice($words, $start, $length))])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> lowercase words: letters and digits between any other characters
     */
    private static function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
