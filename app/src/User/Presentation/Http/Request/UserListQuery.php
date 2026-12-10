<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UserListQuery
{
    public function __construct(
        /** Substring of the email. */
        #[Assert\Length(min: 1, max: 180)]
        public ?string $search = null,
    ) {
    }
}
