<?php

declare(strict_types=1);

namespace App\Tests\Functional\Seeding;

use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Shared\Domain\LocalizedText;

/**
 * Lineage 2 and Path of Exile 2 as every database has them before the shipped games file is imported:
 * the file only adds a logo to Lineage 2 and cannot create it.
 */
trait GamesBeforeT118
{
    private function createGamesBeforeT118(): void
    {
        $now = new \DateTimeImmutable();
        foreach ([['lineage-2', 'Lineage 2', 1], ['poe2', 'Path of Exile 2', 2]] as [$slug, $name, $position]) {
            static::getContainer()->get(GameRepository::class)->save(new Game($slug, new LocalizedText(['ru' => $name, 'en' => $name]), $position, true, $now));
        }
    }
}
