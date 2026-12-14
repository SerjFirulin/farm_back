<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * One checked server of the source. Strings are already cleaned; modes and country are still the values of the source.
 */
final readonly class Cs2ServerRecord
{
    /**
     * @param list<string> $modes parts of the source mode, e.g. ["PUBLIC", "BHOP"] for "PUBLIC+BHOP"
     */
    public function __construct(
        public string $sourceId,
        public string $name,
        public string $address,
        public array $modes,
        public ?string $country,
        public ?int $slots,
    ) {
    }

    public function sourceUrl(): string
    {
        return 'https://monitoringcs2.com/server/'.$this->sourceId;
    }
}
