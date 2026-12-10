<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

enum AttributeType: string
{
    case Text = 'text';
    case Number = 'number';
    case Boolean = 'boolean';
    case Date = 'date';
    case Select = 'select';
    case MultiSelect = 'multi_select';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function hasOptions(): bool
    {
        return self::Select === $this || self::MultiSelect === $this;
    }

    /**
     * Filters match system values; free text and numbers have no catalog filters.
     */
    public function supportsFilter(): bool
    {
        return $this->hasOptions() || self::Boolean === $this;
    }
}
