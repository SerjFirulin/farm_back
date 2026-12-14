<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

enum Cs2SkipReason: string
{
    case InvalidData = 'invalid_data';
    case AlreadyInCatalog = 'already_in_catalog';
    case DuplicateInSource = 'duplicate_in_source';

    public function description(): string
    {
        return match ($this) {
            self::InvalidData => 'id, name, address or port of the source is missing or wrong',
            self::AlreadyInCatalog => 'a server of the game has this address already',
            self::DuplicateInSource => 'the address repeats in the answer',
        };
    }
}
