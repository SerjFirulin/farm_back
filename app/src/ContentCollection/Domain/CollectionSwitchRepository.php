<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\CollectionSwitch;

interface CollectionSwitchRepository
{
    public function findByCode(string $code): ?CollectionSwitch;

    public function save(CollectionSwitch $switch): void;
}
