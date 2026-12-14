<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\AttributeField;
use App\Catalog\Domain\Model\AttributeType;
use App\Shared\Domain\LocalizedText;

/**
 * Narrows the filters of a game to what its visible servers can be told apart by (T-118, ТЗ §9):
 * a choice filter needs at least two different values among the servers and keeps only the options some server has;
 * a yes/no filter needs both an explicit true and an explicit false.
 */
final class VisibleFilters
{
    /**
     * @param array<string, array{field: AttributeField, options: array<string, LocalizedText>}> $definitions  in template order
     * @param list<array<string, mixed>>                                                         $serverValues attribute values of each visible server
     *
     * @return array<string, array{field: AttributeField, options: array<string, LocalizedText>}> the same order
     */
    public static function narrow(array $definitions, array $serverValues): array
    {
        $narrowed = [];

        foreach ($definitions as $key => $definition) {
            $present = self::presentValues($key, $definition['field']->type, $serverValues);

            if (AttributeType::Boolean === $definition['field']->type) {
                if (isset($present['true'], $present['false'])) {
                    $narrowed[$key] = $definition;
                }

                continue;
            }

            $options = array_filter(
                $definition['options'],
                // PHP turns array keys made of digits into integers.
                static fn (int|string $value): bool => isset($present[(string) $value]),
                \ARRAY_FILTER_USE_KEY,
            );

            if (\count($options) >= 2) {
                $narrowed[$key] = ['field' => $definition['field'], 'options' => $options];
            }
        }

        return $narrowed;
    }

    /**
     * @param list<array<string, mixed>> $serverValues
     *
     * @return array<string, true> option values, or "true"/"false" for a yes/no field
     */
    private static function presentValues(string $key, AttributeType $type, array $serverValues): array
    {
        $present = [];

        foreach ($serverValues as $values) {
            $value = $values[$key] ?? null;

            if (AttributeType::Boolean === $type) {
                if (\is_bool($value)) {
                    $present[$value ? 'true' : 'false'] = true;
                }

                continue;
            }

            foreach (\is_array($value) ? $value : [$value] as $item) {
                if (\is_string($item)) {
                    $present[$item] = true;
                }
            }
        }

        return $present;
    }
}
