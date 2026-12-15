<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

/**
 * The league block of an answer of the AI service after the checks of its form, start and quote (T-166, contract, 5.3, 5.4):
 * either the block or the first failed check, with the note of the service when it is known.
 */
final readonly class LeagueAnswer
{
    private function __construct(
        public ?LeagueBlock $block,
        public ?string $failedCheck,
        public ?string $note,
    ) {
    }

    public static function valid(LeagueBlock $block, ?string $note): self
    {
        return new self($block, null, $note);
    }

    public static function invalid(string $check, ?string $note = null): self
    {
        return new self(null, $check, $note);
    }
}
