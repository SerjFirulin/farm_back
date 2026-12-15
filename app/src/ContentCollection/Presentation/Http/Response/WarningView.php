<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionWarning;

/**
 * A warning of a section or a record (T-166, contract, 2.5): show the text, the detail in small print, both as plain text.
 */
final readonly class WarningView
{
    public function __construct(
        public string $code,
        public string $text,
        public ?string $detail,
    ) {
    }

    /**
     * @param list<CollectionWarning> $warnings
     *
     * @return list<self>
     */
    public static function list(array $warnings): array
    {
        return array_map(static fn (CollectionWarning $warning): self => new self($warning->code, $warning->text, $warning->detail), $warnings);
    }
}
