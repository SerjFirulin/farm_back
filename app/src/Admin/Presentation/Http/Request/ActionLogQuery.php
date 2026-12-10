<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ActionLogQuery
{
    public function __construct(
        #[Assert\Positive]
        public ?int $adminId = null,
    ) {
    }
}
