<?php

declare(strict_types=1);

namespace App\User\Presentation\Http\Response;

/**
 * Who is signed in on the site; user is null for a guest or an unusable session cookie.
 */
final readonly class SessionView
{
    public function __construct(
        public ?UserView $user,
    ) {
    }
}
