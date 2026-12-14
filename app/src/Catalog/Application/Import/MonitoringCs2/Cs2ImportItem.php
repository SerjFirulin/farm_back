<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * A server the run adds, with its values mapped onto the template options.
 */
final readonly class Cs2ImportItem
{
    /**
     * @param list<string> $modes option values of the field "mode"
     */
    public function __construct(
        public Cs2ServerRecord $record,
        public array $modes,
        public ?string $country,
    ) {
    }
}
