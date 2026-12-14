<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * The source cannot be used for this run: it failed, answered with something else than the expected list,
 * or the catalog lacks the game, its template or group. Nothing is written.
 */
final class Cs2SourceException extends \RuntimeException
{
}
