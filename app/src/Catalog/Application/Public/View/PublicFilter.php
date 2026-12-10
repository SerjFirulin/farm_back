<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * A catalog filter: GET parameter {key}={value}[,{value}...]. Boolean filters take "true" or "false".
 */
final readonly class PublicFilter
{
    /**
     * @param list<PublicFilterOption> $options empty for boolean filters
     */
    public function __construct(
        public string $key,
        public string $type,
        public string $label,
        public array $options,
    ) {
    }
}
