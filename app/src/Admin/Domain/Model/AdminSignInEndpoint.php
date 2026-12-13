<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

enum AdminSignInEndpoint: string
{
    /** POST /api/v1/admin/auth/login, token in the body. */
    case Login = 'login';

    /** POST /api/v1/admin/auth/session, browser cookie. */
    case Session = 'session';
}
