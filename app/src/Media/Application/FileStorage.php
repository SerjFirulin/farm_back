<?php

declare(strict_types=1);

namespace App\Media\Application;

/**
 * Where uploaded files live. The local implementation can be replaced by an S3-compatible one.
 */
interface FileStorage
{
    /**
     * Copies a local file (e.g. an upload in the temp directory) to $path in the storage.
     */
    public function store(string $sourceFile, string $path): void;

    public function delete(string $path): void;

    public function exists(string $path): bool;

    /**
     * Absolute public URL of the stored file.
     */
    public function url(string $path): string;
}
