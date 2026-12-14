<?php

declare(strict_types=1);

namespace App\Cms\Application\Public;

use App\Cms\Domain\ContentBlockRepository;
use App\Shared\Domain\Locale;

/**
 * Description of a game page: the content block "seo_game_{slug with "_" instead of "-"}" that the frontend shows on the game page.
 * Results are not cached here.
 */
final readonly class GameDescriptions
{
    private const string CODE_PREFIX = 'seo_game_';

    public function __construct(
        private ContentBlockRepository $blocks,
    ) {
    }

    public static function blockCode(string $gameSlug): string
    {
        return self::CODE_PREFIX.str_replace('-', '_', $gameSlug);
    }

    public static function isGameBlockCode(string $code): bool
    {
        return str_starts_with($code, self::CODE_PREFIX);
    }

    /**
     * Slugs of the given games whose description block is active and has text in every given language.
     *
     * @param list<string> $gameSlugs
     * @param list<Locale> $locales
     *
     * @return list<string>
     */
    public function describedGames(array $gameSlugs, array $locales): array
    {
        $complete = [];

        foreach ($this->blocks->active() as $block) {
            $content = $block->content();

            if (null === $content) {
                continue;
            }

            foreach ($locales as $locale) {
                if (null === $content->in($locale)) {
                    continue 2;
                }
            }

            $complete[$block->code()] = true;
        }

        return array_values(array_filter($gameSlugs, static fn (string $slug): bool => isset($complete[self::blockCode($slug)])));
    }
}
