<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Attribute;

/**
 * Characteristics of a server as stored: only values of template fields (labels, order and options
 * are taken from the current template when shown) and complete server-specific attributes.
 *
 * Template values by field type: text: {"ru": ..., "en": ...}; number: int|float; boolean: bool;
 * date: "Y-m-d"; select: option value; multi_select: list of option values.
 *
 * @phpstan-type TemplateValues array<string, mixed>
 * @phpstan-type CustomAttributeData array{key: string, type: string, label: array<string, string>, value: mixed, position: int}
 */
final readonly class ServerAttributes
{
    /**
     * @param TemplateValues            $values template field key => value
     * @param list<CustomAttributeData> $custom
     */
    public function __construct(
        public array $values,
        public array $custom,
    ) {
    }

    public static function empty(): self
    {
        return new self([], []);
    }
}
