<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

use App\Catalog\Domain\Model\ServerProfile;
use App\Shared\Domain\LocalizedText;

/**
 * The card of the current season of one game: a "cards" group with one server, as the league card of Path of Exile 2.
 */
final readonly class SeasonCardSpec
{
    public function __construct(
        public string $gameSlug,
        public string $groupCode,
        public LocalizedText $groupTitle,
        public ServerProfile $server,
    ) {
    }
}
