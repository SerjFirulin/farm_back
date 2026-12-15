<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

enum Cs2SkipReason: string
{
    case InvalidData = 'invalid_data';
    case AlreadyInCatalog = 'already_in_catalog';
    case AlreadyInCatalogSourceId = 'already_in_catalog_source_id';
    case DuplicateInSource = 'duplicate_in_source';
    case Limit = 'limit';
    case NewModeLimit = 'new_mode_limit';

    public function description(): string
    {
        return match ($this) {
            self::InvalidData => 'id, name, address or port of the source is missing or wrong',
            self::AlreadyInCatalog => 'a server of the game has this address already',
            self::AlreadyInCatalogSourceId => 'a server of the game links to this source page already (its address may have changed)',
            self::DuplicateInSource => 'the address or the source page repeats in the answer',
            self::Limit => 'the limit of new servers per run is reached',
            self::NewModeLimit => 'the limit of new options of the field "mode" per run is reached',
        };
    }
}
