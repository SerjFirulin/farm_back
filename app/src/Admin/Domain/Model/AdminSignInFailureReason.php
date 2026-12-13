<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

enum AdminSignInFailureReason: string
{
    /** Wrong password or unknown email. */
    case InvalidCredentials = 'invalid_credentials';

    /** Rejected without checking the password: the account delay after failed attempts lasts. */
    case AccountLimited = 'account_limited';

    /** Rejected without checking the password: the delay of the trusted device after its failed attempts lasts. */
    case DeviceLimited = 'device_limited';
}
