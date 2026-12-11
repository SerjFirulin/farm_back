<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Shared\Domain\Locale;

/**
 * Builds the title and description of a static page from its name and text. All texts and the fixed words
 * are in one language. Static pages have no manual SEO.
 */
final readonly class PageSeoGenerator
{
    private const int TITLE_LIMIT = 65;
    private const int DESCRIPTION_LIMIT = 160;

    /** A shorter text is preceded by the page name. */
    private const int SUFFICIENT_TEXT = 70;

    /**
     * "{name} — {site name}" when it fits, otherwise the name alone.
     */
    public function title(string $name, ?string $siteName): string
    {
        $name = SeoText::line($name);
        $withSite = null === $siteName ? null : $name.' — '.$siteName;

        if (null !== $withSite && mb_strlen($withSite) <= self::TITLE_LIMIT) {
            return $withSite;
        }

        return SeoText::truncate($name, self::TITLE_LIMIT);
    }

    /**
     * @param string $content page text, HTML or plain
     */
    public function description(string $name, string $content, Locale $locale): string
    {
        $name = SeoText::line($name);
        $text = SeoText::fromBody($content);

        $description = match (true) {
            '' === $text => SeoText::sentence($name).match ($locale) {
                Locale::Ru => ' Информация на сайте каталога игровых серверов.',
                Locale::En => ' Information on the game server catalog website.',
            },
            mb_strlen($text) < self::SUFFICIENT_TEXT => SeoText::sentence($name).' '.$text,
            default => $text,
        };

        return SeoText::truncate($description, self::DESCRIPTION_LIMIT);
    }
}
