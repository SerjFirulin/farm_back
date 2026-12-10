<?php

declare(strict_types=1);

namespace App\Settings\Domain;

use App\Settings\Domain\Model\SiteSettings;

interface SiteSettingsRepository
{
    /**
     * The stored settings, or a new empty record when nothing has been saved yet.
     */
    public function get(): SiteSettings;

    public function save(SiteSettings $settings): void;
}
