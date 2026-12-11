<?php

declare(strict_types=1);

namespace App\News\Application;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * The one rule for the link to the original of a news: the admin API and "app:news:import" both use it.
 * An empty value is allowed (no link); the caller turns an empty string into null.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class NewsSourceUrl extends Compound
{
    public const int MAX_LENGTH = 2048;

    /**
     * @param array<array-key, mixed> $options
     *
     * @return list<\Symfony\Component\Validator\Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(max: self::MAX_LENGTH),
            new Assert\Url(protocols: ['http', 'https'], requireTld: true),
            // The standard URL rule accepts "user:pass@host"; a link to the original must not carry credentials (T-068).
            new Assert\Regex(pattern: '~^[a-z][a-z0-9+.-]*://[^/?#]*@~i', message: 'This value is not a valid URL.', match: false),
        ];
    }
}
