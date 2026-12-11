<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Shared\Domain\Locale;

/**
 * Open Graph locales ("og:locale") of the site languages.
 */
final class OpenGraphLocale
{
    public static function of(Locale $locale): string
    {
        return match ($locale) {
            Locale::Ru => 'ru_RU',
            Locale::En => 'en_US',
        };
    }

    /**
     * @param list<array{hreflang: string, url: string}> $alternates hreflang links of the page
     *
     * @return list<string> locales of the page languages other than $current
     */
    public static function alternates(array $alternates, Locale $current): array
    {
        $locales = [];

        foreach ($alternates as $alternate) {
            // "x-default" is not a language.
            $locale = Locale::tryFrom($alternate['hreflang']);

            if (null !== $locale && $locale !== $current) {
                $locales[] = self::of($locale);
            }
        }

        return $locales;
    }
}
