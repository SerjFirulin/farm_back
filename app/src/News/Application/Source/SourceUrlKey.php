<?php

declare(strict_types=1);

namespace App\News\Application\Source;

/**
 * Comparison key of the link to the original of a news (T-140): two links lead to the same original when their keys are equal.
 * The scheme and the host are lowercased, the fragment and the trailing "/" of the path are dropped, the query is kept as is.
 * The stored link itself is never changed.
 */
final class SourceUrlKey
{
    private const string URL_PATTERN = '~^([a-z][a-z0-9+.-]*)://([^/?]*)([^?]*)(\?.*)?$~isD';

    public static function of(string $url): string
    {
        $withoutFragment = explode('#', $url, 2)[0];

        if (1 !== preg_match(self::URL_PATTERN, $withoutFragment, $parts)) {
            return $withoutFragment;
        }

        return strtolower($parts[1]).'://'.strtolower($parts[2]).rtrim($parts[3], '/').($parts[4] ?? '');
    }
}
