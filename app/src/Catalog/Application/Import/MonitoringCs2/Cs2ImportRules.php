<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * Rules of a run on top of the common ones (checks of the source data, duplicates by address and by source page).
 * The manual command keeps the behavior of T-118; the scheduled collection adds the rules of T-165 (document analyst, С1–С7)
 * and of T-166 (Р3: new options of the filter "Режим").
 */
final readonly class Cs2ImportRules
{
    /**
     * @param int|null $maxNew              at most this many new servers per run, the rest is skipped with "limit"; null — no limit
     * @param bool     $guardGroup          add nothing when the group "new" is missing, switched off or has an ordinary placement of a VIP server
     * @param bool     $rejectMostlyInvalid fail with "format changed" when more than half of the received servers are invalid
     * @param int|null $maxNewModes         at most this many new options of the field "mode" per run; a server that needs more
     *                                      is skipped with "new_mode_limit"; null — only the common limit of new options
     */
    public function __construct(
        public ?int $maxNew,
        public bool $guardGroup,
        public bool $rejectMostlyInvalid,
        public ?int $maxNewModes = null,
    ) {
        if (null !== $maxNew && $maxNew < 1) {
            throw new \InvalidArgumentException('The limit of new servers must be at least 1.');
        }

        if (null !== $maxNewModes && $maxNewModes < 0) {
            throw new \InvalidArgumentException('The limit of new modes cannot be negative.');
        }
    }

    public static function manual(): self
    {
        return new self(null, false, false);
    }

    public static function scheduled(int $maxNew, int $maxNewModes): self
    {
        return new self($maxNew, true, true, $maxNewModes);
    }
}
