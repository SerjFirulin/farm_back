<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\SeasonCards;

use App\Catalog\Application\Import\LogoSpec;
use App\Catalog\Domain\Model\ServerProfile;
use App\Shared\Domain\LocalizedText;

/**
 * The card of the current season of one game: a "cards" group with one server, as the league card of Path of Exile 2.
 */
final readonly class SeasonCardSpec
{
    /**
     * @param LogoSpec|null $logo picture of the card (the logo of its server); null when the data file gives none
     */
    public function __construct(
        public string $gameSlug,
        public string $groupCode,
        public LocalizedText $groupTitle,
        public ServerProfile $server,
        public ?LogoSpec $logo,
    ) {
    }
}
