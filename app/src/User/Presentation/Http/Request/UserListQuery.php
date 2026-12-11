<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Request;

use App\Shared\Presentation\Http\Request\SearchTerm;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UserListQuery
{
    /** Substring of the email. */
    #[Assert\Length(min: 1, max: 180)]
    public ?string $search;

    public function __construct(
        ?string $search = null,
    ) {
        $this->search = SearchTerm::normalize($search);
    }
}
