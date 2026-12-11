<?php

declare(strict_types=1);

namespace App\Settings\Presentation\Http\Response;

use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;
use App\Settings\Domain\Model\SiteSettings;

final readonly class SiteSettingsView
{
    /**
     * @param array<string, string>|null $siteName
     * @param list<string>               $feedbackEmails
     * @param array<string, string>|null $defaultMetaTitle
     * @param array<string, string>|null $defaultMetaDescription
     * @param list<string>               $languages
     */
    public function __construct(
        public ?array $siteName,
        public ?string $siteUrl,
        public array $feedbackEmails,
        public ?array $defaultMetaTitle,
        public ?array $defaultMetaDescription,
        public ?string $robotsTxt,
        public ?MediaReference $ogImage,
        public string $mainLanguage,
        public array $languages,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param list<string> $languages
     */
    public static function fromSettings(SiteSettings $settings, MediaUrls $media, string $mainLanguage, array $languages): self
    {
        return new self(
            $settings->siteName()?->toArray(),
            $settings->siteUrl(),
            $settings->feedbackEmails(),
            $settings->defaultMetaTitle()?->toArray(),
            $settings->defaultMetaDescription()?->toArray(),
            $settings->robotsTxt(),
            MediaReference::of($settings->ogImage(), $media),
            $mainLanguage,
            $languages,
            $settings->updatedAt(),
        );
    }
}
