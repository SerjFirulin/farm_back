<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

/**
 * The data file of the season cards is missing, has a wrong structure or names a game that is not in the catalog.
 */
final class SeasonCardsDataException extends \RuntimeException
{
}
