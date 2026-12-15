<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

/**
 * Text of a source record for the sections and the AI service (T-166, document analyst, 2.1; contract, 5.1):
 * without HTML and control characters, spaces collapsed, at most 16 000 characters. The markers that frame the record
 * in the request to the AI service are cut out, so the text cannot close its frame.
 */
final class FeedText
{
    public const int MAX_LENGTH = 16_000;

    /**
     * @return array{text: string, truncated: bool}
     */
    public static function fromHtml(string $html): array
    {
        $withoutCode = (string) preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', mb_scrub($html));
        $withoutTags = (string) preg_replace('~<[^>]*>~', ' ', $withoutCode);

        return self::fromPlain(html_entity_decode($withoutTags, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return array{text: string, truncated: bool}
     */
    public static function fromPlain(string $text): array
    {
        $clean = trim((string) preg_replace('/[\s\x00-\x1F\x7F\x{00A0}\x{200B}]+/u', ' ', mb_scrub($text)));

        // Repeated: cutting "<source_<source_recordrecord" leaves a new marker.
        do {
            $previous = $clean;
            $clean = (string) preg_replace('~</?source_record~i', '', $clean);
        } while ($clean !== $previous);
        $truncated = mb_strlen($clean) > self::MAX_LENGTH;

        return ['text' => $truncated ? mb_substr($clean, 0, self::MAX_LENGTH) : $clean, 'truncated' => $truncated];
    }
}
