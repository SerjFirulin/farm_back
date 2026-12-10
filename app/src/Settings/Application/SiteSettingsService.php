<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Settings\Domain\Model\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use App\Shared\Application\Cache\Cache;
use Psr\Clock\ClockInterface;

final readonly class SiteSettingsService
{
    /** SEO data, sitemap and robots.txt depend on the settings. */
    public const string CACHE_TAG = 'settings';

    public function __construct(
        private SiteSettingsRepository $settings,
        private Cache $cache,
        private ClockInterface $clock,
    ) {
    }

    public function current(): SiteSettings
    {
        return $this->settings->get();
    }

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
            $this->clock->now(),
        );
        $this->settings->save($settings);
        $this->cache->invalidateTags([self::CACHE_TAG]);

        return $settings;
    }
}
