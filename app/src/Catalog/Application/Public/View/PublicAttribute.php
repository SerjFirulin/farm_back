<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * One characteristic of a server card in the request language.
 * value: text: string; number: int|float; boolean: bool; date: "Y-m-d"; select: option value; multi_select: list of option values.
 * valueLabel: option label(s) for select types, null otherwise.
 */
final readonly class PublicAttribute
{
    /**
     * @param string|list<string>|null $valueLabel
     */
    public function __construct(
        public string $key,
        public string $type,
        public string $label,
        public mixed $value,
        public string|array|null $valueLabel,
    ) {
    }
}
