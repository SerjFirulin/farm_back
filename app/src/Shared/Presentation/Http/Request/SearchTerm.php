<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Request;

final class SearchTerm
{
    /**
     * Strips whitespace (including Unicode spaces) from both ends; a term of only whitespace means "no search".
     */
    public static function normalize(?string $term): ?string
    {
        if (null === $term) {
            return null;
        }

        $trimmed = preg_replace('/^[\s\p{Z}\p{Cc}]+|[\s\p{Z}\p{Cc}]+$/u', '', $term);
        if (null === $trimmed) {
            return $term;
        }

        return '' === $trimmed ? null : $trimmed;
    }
}
