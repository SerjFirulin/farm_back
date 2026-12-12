<?php

declare(strict_types=1);

namespace App\Settings\Presentation\Http\Request;

use App\Settings\Application\SiteSettingsData;
use App\Shared\Presentation\Http\Request\NoNullCharacter;
use App\Shared\Presentation\Http\Request\ShortLocalizedTextRequest;
use App\Shared\Presentation\Http\Request\SummaryLocalizedTextRequest;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SiteSettingsRequest
{
    /**
     * @param list<string> $feedbackEmails
     */
    public function __construct(
        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $siteName = null,

        #[Assert\Url(requireTld: false)]
        #[Assert\Length(max: 255)]
        public ?string $siteUrl = null,

        #[Assert\All([new Assert\NotBlank(), new Assert\Email()])]
        #[Assert\Count(max: 20)]
        public array $feedbackEmails = [],

        #[Assert\Valid]
        public ?ShortLocalizedTextRequest $defaultMetaTitle = null,

        #[Assert\Valid]
        public ?SummaryLocalizedTextRequest $defaultMetaDescription = null,

        #[Assert\Length(max: 10000)]
        #[NoNullCharacter]
        public ?string $robotsTxt = null,

        /** Uploaded JPEG or PNG for link previews; null removes the image. */
        #[Assert\Positive]
        public ?int $ogImageId = null,
    ) {
    }

    public function toData(): SiteSettingsData
    {
        return new SiteSettingsData(
            $this->siteName?->toLocalizedText(),
            null === $this->siteUrl ? null : rtrim($this->siteUrl, '/'),
            $this->feedbackEmails,
            $this->defaultMetaTitle?->toLocalizedText(),
            $this->defaultMetaDescription?->toLocalizedText(),
            null === $this->robotsTxt || '' === trim($this->robotsTxt) ? null : $this->robotsTxt,
            $this->ogImageId,
        );
    }
}
