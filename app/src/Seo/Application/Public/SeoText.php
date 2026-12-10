<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

/**
 * Turns page texts into one-line plain text for meta tags. Lengths are in Unicode characters.
 */
final class SeoText
{
    /** Cannot occur in stored texts: PostgreSQL JSONB rejects it. */
    private const string BLOCK_END = "\0";

    /**
     * Plain text in one line: line breaks, non-breaking and repeated spaces become one space.
     */
    public static function line(string $text): string
    {
        return trim(self::replace('/[\s\p{Z}]+/u', ' ', $text));
    }

    /**
     * Text of an article body, which may be HTML or plain text.
     */
    public static function fromBody(string $body): string
    {
        if (!self::isHtml($body)) {
            return self::line($body);
        }

        $text = self::replace('~<!--.*?(?:-->|\z)|<(script|style)\b[^>]*>.*?(?:</\1\s*>|\z)~is', ' ', $body);
        $text = self::replace('~</(?:h[1-6]|li)\s*>~i', self::BLOCK_END, $text);
        $text = self::replace('~</?[a-z](?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\')|=)*+>~i', ' ', $text);
        $text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = self::endBlocks($text);

        return self::line(self::replace('/[\s\p{Z}]+(?=[.,;:!?…)»])/u', '', $text));
    }

    /**
     * Cuts at a word boundary, unless that would drop more than half of the limit.
     *
     * @param string $ending added to a shortened text, counted in the limit
     */
    public static function truncate(string $text, int $limit, string $ending = '…'): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $available = $limit - mb_strlen($ending);
        $cut = mb_substr($text, 0, $available);
        $cutsWord = 1 !== preg_match('/^\p{P}*(?:\s|$)/u', mb_substr($text, $available));

        if ($cutsWord) {
            $lastSpace = mb_strrpos($cut, ' ');

            if (false !== $lastSpace && $lastSpace * 2 >= $limit) {
                $cut = mb_substr($cut, 0, $lastSpace);
            }
        }

        return mb_rtrim($cut, ' .,;:!?-–—(«"').$ending;
    }

    /**
     * Adds a full stop when the text does not end a sentence yet.
     */
    public static function sentence(string $text): string
    {
        return 1 === preg_match('/[.!?…]$/u', $text) ? $text : $text.'.';
    }

    /**
     * Same check as on the site, /<[a-z][\s\S]*>/i, without its backtracking on long texts.
     */
    private static function isHtml(string $body): bool
    {
        if (1 !== preg_match('/<[a-z]/i', $body, $match, \PREG_OFFSET_CAPTURE)) {
            return false;
        }

        return false !== strpos($body, '>', $match[0][1]);
    }

    /**
     * Headings and list items become sentences, so that they do not merge with the following text.
     */
    private static function endBlocks(string $text): string
    {
        $text = self::replace('/[\s\p{Z}]*+\x00[\s\p{Z}\x00]*+/u', self::BLOCK_END, $text);
        $text = self::replace('/(?<=[.,;:!?…])\x00|^\x00/u', ' ', $text);

        return str_replace(self::BLOCK_END, '. ', $text);
    }

    private static function replace(string $pattern, string $replacement, string $text): string
    {
        return preg_replace($pattern, $replacement, $text) ?? throw new \RuntimeException('SEO text cannot be processed: '.preg_last_error_msg());
    }
}
