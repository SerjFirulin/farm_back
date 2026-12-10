<?php

declare(strict_types=1);

namespace App\Media\Application;

/**
 * A validated image upload in a temporary file. The MIME type is detected from the content, not from the client.
 */
final readonly class UploadedImage
{
    public function __construct(
        public string $temporaryFile,
        public string $mimeType,
    ) {
    }
}
