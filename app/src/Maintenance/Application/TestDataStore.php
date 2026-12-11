<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

use App\Shared\Domain\Exception\DomainRuleViolation;

interface TestDataStore
{
    /**
     * Deletes the test data in one transaction. Without $commit the transaction is rolled back,
     * so the report shows exactly what a real run would delete and keep.
     *
     * @throws DomainRuleViolation when a kept game does not exist
     */
    public function clean(CleanupCriteria $criteria, bool $commit): CleanupReport;
}
