<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Media\Application\MediaLibrary;
use App\Settings\Domain\Model\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use App\Shared\Application\Cache\Cache;
use App\Shared\Application\Exception\NotFound;
use Psr\Clock\ClockInterface;

final readonly class SiteSettingsService
{
    /** SEO data, sitemap and robots.txt depend on the settings. */
    public const string CACHE_TAG = 'settings';

    public function __construct(
        private SiteSettingsRepository $settings,
        private MediaLibrary $media,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function current(): SiteSettings
    {
        return $this->settings->get();
    }

    /**
     * @throws NotFound when the social preview image is not in the media library
     */
    public function update(SiteSettingsData $data): SiteSettings
    {
        $settings = $this->settings->get();
        $settings->update(
            $data->siteName,
            $data->siteUrl,
            $data->feedbackEmails,
            $data->defaultMetaTitle,
            $data->defaultMetaDescription,
            $data->robotsTxt,
            $this->media->find($data->ogImageId),
            $this->clock->now(),
        );
        $this->settings->save($settings);
        $this->cache->invalidateTags([self::CACHE_TAG]);

        return $settings;
    }
}
