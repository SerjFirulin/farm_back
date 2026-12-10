<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Shared\Domain\Locale;

/**
 * Generated texts of a chronicle page without manual SEO.
 */
final class ChronicleSeoTexts
{
    /**
     * Meta title and H1.
     */
    public static function title(string $game, string $chronicle, Locale $locale): string
    {
        return match ($locale) {
            Locale::Ru => \sprintf('Топ серверов %s %s', $game, $chronicle),
            Locale::En => \sprintf('Top %s %s Servers', $game, $chronicle),
        };
    }

    public static function description(string $game, string $chronicle, Locale $locale): string
    {
        return match ($locale) {
            Locale::Ru => \sprintf('Серверы %s %s по числу лайков: рейты и даты открытия в одном списке.', $game, $chronicle),
            Locale::En => \sprintf('%s %s servers sorted by likes, with rates and opening dates in one list.', $game, $chronicle),
        };
    }

    /**
     * Added to the meta title from the second page of the server list.
     */
    public static function listPageSuffix(int $listPage, Locale $locale): string
    {
        return match ($locale) {
            Locale::Ru => ' — страница '.$listPage,
            Locale::En => ' — page '.$listPage,
        };
    }
}
