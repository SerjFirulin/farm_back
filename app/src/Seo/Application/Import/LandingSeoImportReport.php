<?php

declare(strict_types=1);

namespace App\Seo\Application\Import;

/**
 * Outcome of one run. In the preview the lists say what would be done, in the execute mode what was done.
 */
final readonly class LandingSeoImportReport
{
    /**
     * @param list<string> $created         pages that got an SEO entry with the default texts ("rates/x1", "new-servers")
     * @param list<string> $existing        pages that already have an entry: nothing is touched there
     * @param list<string> $gamePageChanged fields of the game page SEO set to the new value
     * @param list<string> $gamePageKept    fields of the game page SEO left alone: changed in the admin panel
     */
    public function __construct(
        public bool $executed,
        public array $created,
        public array $existing,
        public array $gamePageChanged,
        public array $gamePageKept,
    ) {
    }

    public function hasChanges(): bool
    {
        return [] !== $this->created || [] !== $this->gamePageChanged;
    }
}
