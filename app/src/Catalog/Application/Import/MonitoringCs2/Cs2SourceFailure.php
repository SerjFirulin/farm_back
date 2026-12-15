<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * Why a run could not use the source or the catalog.
 */
enum Cs2SourceFailure
{
    /** No answer: connection, DNS, timeout. */
    case Unavailable;

    /** An answer with a status other than 200, redirects included. */
    case HttpError;

    /** Not JSON, not a list, more servers than requested. */
    case InvalidResponse;

    case TooLarge;

    /** More than half of the servers in the answer are invalid. */
    case FormatChanged;

    /** The catalog has no game cs2, its template or the group "new". */
    case CatalogNotReady;
}
