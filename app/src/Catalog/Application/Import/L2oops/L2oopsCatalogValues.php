<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

use App\Catalog\Domain\Model\AttributeOption;

/**
 * Mapping of source labels to language-independent catalog values and site normalization used to detect duplicates.
 */
final class L2oopsCatalogValues
{
    public const int MAX_LABEL_LENGTH = 30;

    /** @var list<string> chronicle labels of l2oops.com that the import accepts */
    private const array CHRONICLES = [
        'High Five', 'Interlude', 'Interlude+', 'Essence', 'GoD', 'C1', 'C2', 'C3', 'C4', 'C5',
        'Classic', 'Gracia Final', 'Gracia Epilogue', 'Salvation', 'Freya', 'Kamael',
    ];

    public static function isSupportedRate(string $label): bool
    {
        return mb_strlen($label) <= self::MAX_LABEL_LENGTH && (1 === preg_match('/^x\d{1,7}k?$/D', $label) || 'GVE' === $label);
    }

    public static function isSupportedChronicle(string $label): bool
    {
        return mb_strlen($label) <= self::MAX_LABEL_LENGTH && \in_array($label, self::CHRONICLES, true);
    }

    /**
     * "High Five" => "high-five", "Interlude+" => "interlude-plus", "x1200" => "x1200".
     * Returns null when the label cannot be a catalog option value.
     */
    public static function slug(string $label): ?string
    {
        $slug = strtolower(str_replace('+', ' plus', trim($label)));
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');

        return 1 === preg_match(AttributeOption::VALUE_PATTERN, $slug) ? $slug : null;
    }

    /**
     * Host without "www" and the path without a trailing slash; scheme, case, query, fragment and tracking parameters are ignored.
     */
    public static function normalizeSite(string $url): ?string
    {
        $url = trim($url);
        if ('' === $url) {
            return null;
        }
        if (!str_contains($url, '://')) {
            $url = 'https://'.$url;
        }
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['host']) || '' === $parts['host']) {
            return null;
        }

        $host = strtolower($parts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host.rtrim($parts['path'] ?? '', '/');
    }

    /**
     * Values of a stored attribute as slugs: select value, multi select list or text translations.
     *
     * @return list<string>
     */
    public static function storedSlugs(mixed $value): array
    {
        if (\is_string($value)) {
            $slug = self::slug($value);

            return null === $slug ? [] : [$slug];
        }
        if (!\is_array($value)) {
            return [];
        }

        $slugs = [];
        foreach ($value as $item) {
            foreach (self::storedSlugs($item) as $slug) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }
}
