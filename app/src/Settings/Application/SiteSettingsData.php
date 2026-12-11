<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Shared\Domain\LocalizedText;

final readonly class SiteSettingsData
{
    /**
     * @param list<string> $feedbackEmails
     */
    public function __construct(
        public ?LocalizedText $siteName,
        public ?string $siteUrl,
        public array $feedbackEmails,
        public ?LocalizedText $defaultMetaTitle,
        public ?LocalizedText $defaultMetaDescription,
        public ?string $robotsTxt,
        public ?int $ogImageId,
    ) {
    }
}
