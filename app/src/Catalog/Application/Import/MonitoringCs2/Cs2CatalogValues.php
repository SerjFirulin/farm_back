<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * How values of monitoringcs2.com map onto the template "CS2: сервер" (T-118 contract §6.2).
 */
final class Cs2CatalogValues
{
    /** Source mode without case and spaces => option value; the modes seen in the API on 14.12.2026. */
    private const array MODES = [
        'public' => 'public',
        'bhop' => 'bhop',
        'awp' => 'awp',
        'dm' => 'dm',
        'deathmatch' => 'dm',
        'retake' => 'retake',
        'surf' => 'surf',
        'zombie' => 'zombie',
        'jailbreak' => 'jail',
        '5x5' => '5v5',
        'duels' => 'duels',
        'minigame' => 'minigame',
        'hvh' => 'hvh',
        'randomskills' => 'random-skills',
        'randommodels' => 'random-models',
        'wallhack' => 'wallhack',
        'wars' => 'wars',
        'maniac' => 'maniac',
        'warcraft' => 'warcraft',
    ];

    /**
     * Option value of a source mode: the known one, otherwise latin letters and digits joined by "-"; null when nothing is left.
     */
    public static function modeValue(string $mode): ?string
    {
        $key = mb_strtolower((string) preg_replace('/\s+/u', '', $mode));
        if (\array_key_exists($key, self::MODES)) {
            return self::MODES[$key];
        }

        $slug = rtrim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', $key), '-'), 0, 50), '-');

        return '' === $slug ? null : $slug;
    }
}
