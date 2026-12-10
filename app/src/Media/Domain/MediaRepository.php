<?php

declare(strict_types=1);

namespace App\Media\Domain;

use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface MediaRepository
{
    public function save(MediaFile $file): void;

    /**
     * @throws DomainConflict when a game, server or news item still uses the file
     */
    public function remove(MediaFile $file): void;

    public function findById(int $id): ?MediaFile;

    /**
     * @return Page<MediaFile> newest first
     */
    public function paginate(PageRequest $request): Page;
}
