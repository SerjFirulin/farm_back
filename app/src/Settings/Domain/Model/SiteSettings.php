<?php

declare(strict_types=1);

namespace App\Settings\Domain\Model;

use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\LocalizedText;

/**
 * Site-wide settings edited in the administration panel; a single record.
 * Languages are not here: RU/EN and the main language are fixed in the application configuration.
 */
class SiteSettings
{
    private ?int $id = null;

    private ?LocalizedText $siteName = null;

    /** Public site address without a trailing slash, e.g. "https://example.com". */
    private ?string $siteUrl = null;

    /** @var list<string> recipients of new feedback notifications */
    private array $feedbackEmails = [];

    private ?LocalizedText $defaultMetaTitle = null;

    private ?LocalizedText $defaultMetaDescription = null;

    /** Custom robots.txt; null means the generated default. */
    private ?string $robotsTxt = null;

    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @param list<string> $feedbackEmails
     */
    public function update(
        ?LocalizedText $siteName,
        ?string $siteUrl,
        array $feedbackEmails,
        ?LocalizedText $defaultMetaTitle,
        ?LocalizedText $defaultMetaDescription,
        ?string $robotsTxt,
        \DateTimeImmutable $now,
    ): void {
        if (null !== $siteUrl && 1 !== preg_match('~^https?://[^/\s?#]+$~', $siteUrl)) {
            throw new DomainRuleViolation('invalid_site_url', 'Site URL must be like "https://example.com" without a path or trailing slash.');
        }

        $this->siteName = $siteName;
        $this->siteUrl = $siteUrl;
        $this->feedbackEmails = array_values(array_unique(array_map(mb_strtolower(...), $feedbackEmails)));
        $this->defaultMetaTitle = $defaultMetaTitle;
        $this->defaultMetaDescription = $defaultMetaDescription;
        $this->robotsTxt = $robotsTxt;
        $this->updatedAt = $now;
    }

    public function siteName(): ?LocalizedText
    {
        return $this->siteName;
    }

    public function siteUrl(): ?string
    {
        return $this->siteUrl;
    }

    /**
     * @return list<string>
     */
    public function feedbackEmails(): array
    {
        return $this->feedbackEmails;
    }

    public function defaultMetaTitle(): ?LocalizedText
    {
        return $this->defaultMetaTitle;
    }

    public function defaultMetaDescription(): ?LocalizedText
    {
        return $this->defaultMetaDescription;
    }

    public function robotsTxt(): ?string
    {
        return $this->robotsTxt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
