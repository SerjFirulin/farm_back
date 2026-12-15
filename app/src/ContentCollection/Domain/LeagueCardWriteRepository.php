<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\LeagueCardWrite;

interface LeagueCardWriteRepository
{
    public function findByServerId(int $serverId): ?LeagueCardWrite;

    public function save(LeagueCardWrite $write): void;
}
