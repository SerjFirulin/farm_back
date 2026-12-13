<?php

declare(strict_types=1);

namespace App\Admin\Domain;

use App\Admin\Domain\Model\AdminSignInFailure;

interface AdminSignInFailureLog
{
    public function record(AdminSignInFailure $failure): void;

    /**
     * @return int number of removed records
     */
    public function removeOccurredBefore(\DateTimeImmutable $threshold): int;
}
