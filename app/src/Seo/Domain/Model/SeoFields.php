<?php

declare(strict_types=1);

namespace App\Seo\Domain\Model;

use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * SEO values set manually by the administrator; every field is optional and falls back to generated values.
 * The heading and the plain text (not HTML) are shown only on chronicle pages and are never generated.
 */
final readonly class SeoFields
{
    public const array ROBOTS = ['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'];

    public function __construct(
        public ?LocalizedText $metaTitle,
        public ?LocalizedText $metaDescription,
        public ?LocalizedText $metaKeywords,
        public ?LocalizedText $h1,
        public ?LocalizedText $ogTitle,
        public ?LocalizedText $ogDescription,
        public ?MediaFile $ogImage,
        public ?string $canonicalUrl,
        public ?string $robots,
        public ?LocalizedText $textTitle = null,
        public ?LocalizedText $text = null,
    ) {
        if (null !== $robots && !\in_array($robots, self::ROBOTS, true)) {
            throw new DomainRuleViolation('invalid_robots', \sprintf('Robots must be one of: %s.', implode(', ', self::ROBOTS)));
        }
    }
}
