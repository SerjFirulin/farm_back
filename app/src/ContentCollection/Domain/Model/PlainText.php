<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Texts of results come from sources and the AI service: they are kept as plain text without control characters
 * and cut to the stored limits.
 */
final class PlainText
{
    /**
     * One line: control characters become spaces; null for an empty result.
     */
    public static function cut(?string $value, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }

        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($value)));

        return '' === $clean ? null : mb_substr($clean, 0, $maxLength);
    }

    /**
     * Several lines: line breaks are kept, other control characters are removed.
     */
    public static function cutLines(?string $value, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }

        $clean = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', '', str_replace("\r\n", "\n", mb_scrub($value)));

        return '' === trim($clean) ? null : mb_substr($clean, 0, $maxLength);
    }
}
