<?php

declare(strict_types=1);

namespace App\Admin\Domain;

use App\Admin\Domain\Model\AdminActionLogEntry;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface AdminActionLog
{
    public function record(int $adminId, string $method, string $path, int $statusCode, \DateTimeImmutable $at): void;

    /**
     * @return Page<AdminActionLogEntry> newest first
     */
    public function paginate(PageRequest $request, ?int $adminId): Page;
}
