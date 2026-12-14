<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * A section of the openings page: today, next_7_days, later or recently_opened.
 */
final readonly class PublicOpeningSection
{
    /**
     * @param list<PublicServer> $servers in display order
     */
    public function __construct(
        public string $code,
        public array $servers,
    ) {
    }

    /**
     * @param list<PublicServer> $servers
     */
    public function withServers(array $servers): self
    {
        return new self($this->code, $servers);
    }
}
