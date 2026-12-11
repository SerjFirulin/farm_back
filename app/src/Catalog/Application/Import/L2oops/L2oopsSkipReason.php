<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

enum L2oopsSkipReason: string
{
    case NoSite = 'no_site';
    case DuplicateInSource = 'duplicate_in_source';
    case AlreadyInCatalog = 'already_in_catalog';
    case UnsupportedData = 'unsupported_data';
    case NoGroup = 'no_group';

    public function description(): string
    {
        return match ($this) {
            self::NoSite => 'no site address in the open data of the source',
            self::DuplicateInSource => 'same site, chronicle and rate already taken from another announcement',
            self::AlreadyInCatalog => 'server with the same site, chronicle and rate is already in the catalog',
            self::UnsupportedData => 'chronicle or rate cannot be mapped to catalog values',
            self::NoGroup => 'catalog group for the placement does not exist',
        };
    }
}
