<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Section;

use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A section of content collection (servers of a game, news, league cards). A new section is a new class that
 * implements this interface: it is picked up by the registry, the schedule, the admin API and the screen.
 *
 * The section reads its source and writes its records itself, in its own transaction, and reports every record it
 * considered. It must not write anything in a dry run. A source failure is reported as a failed result, not thrown.
 */
#[AutoconfigureTag(self::TAG)]
interface CollectionSection
{
    public const string TAG = 'app.content_collection.section';

    /**
     * Stable code: lowercase letters, digits and "_", up to 32 characters; "all" is reserved for the whole collection.
     */
    public function code(): string;

    /**
     * Name on the admin screen, in Russian.
     */
    public function name(): string;

    /**
     * Where the data comes from, as text for the admin screen.
     */
    public function source(): string;

    /**
     * Order of execution and display.
     */
    public function position(): int;

    /**
     * At most this many new records per run; null when the section has no limit.
     */
    public function limitPerRun(): ?int;

    /**
     * What keeps the section from working, known without a run (no key, wrong settings); null when nothing does.
     * Shown on the admin screen; must not send requests.
     */
    public function notice(): ?SectionNotice;

    public function collect(SectionContext $context): SectionResult;
}
