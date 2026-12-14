<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

final readonly class Cs2ParseResult
{
    /**
     * @param list<Cs2ServerRecord> $records
     * @param list<string>          $invalid source id of each invalid server, or "#N" (place in the answer) without a valid id
     */
    public function __construct(
        public int $received,
        public array $records,
        public array $invalid,
    ) {
    }
}
