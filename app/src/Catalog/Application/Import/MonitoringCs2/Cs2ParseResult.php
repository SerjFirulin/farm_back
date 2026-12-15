<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

final readonly class Cs2ParseResult
{
    /**
     * @param list<Cs2ServerRecord> $records
     * @param list<string>          $invalid source id of each invalid server, or "#N" (place in the answer) without a valid id
     * @param list<string>          $order   source ids (or "#N") of all servers in the order of the answer, that is of the rating
     */
    public function __construct(
        public int $received,
        public array $records,
        public array $invalid,
        public array $order,
    ) {
    }
}
