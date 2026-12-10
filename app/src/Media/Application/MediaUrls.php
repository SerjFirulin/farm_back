<?php

declare(strict_types=1);

namespace App\Media\Application;

use App\Media\Domain\Model\MediaFile;

interface MediaUrls
{
    /**
     * Absolute public URL of the file.
     */
    public function url(MediaFile $file): string;
}
