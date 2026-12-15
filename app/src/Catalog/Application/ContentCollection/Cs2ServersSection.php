<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * Section "Серверы CS2": new Counter-Strike 2 servers from the monitoringcs2.com API (T-165).
 * The framework of T-165 П3 registers the section; reading the source and adding servers come with П4.
 */
final readonly class Cs2ServersSection implements CollectionSection
{
    public const string CODE = 'servers_cs2';

    public const int LIMIT_PER_RUN = 5;

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Серверы CS2';
    }

    public function source(): string
    {
        return 'monitoringcs2.com';
    }

    public function position(): int
    {
        return 1;
    }

    public function limitPerRun(): int
    {
        return self::LIMIT_PER_RUN;
    }

    public function collect(SectionContext $context): SectionResult
    {
        return SectionResult::ok(null, []);
    }
}
