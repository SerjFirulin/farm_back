<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

enum AdminSignInFailureReason: string
{
    /** Wrong password or unknown email. */
    case InvalidCredentials = 'invalid_credentials';

    /** Rejected without checking the password: the account delay after failed attempts lasts. */
    case AccountLimited = 'account_limited';
}
