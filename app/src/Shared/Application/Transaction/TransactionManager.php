<?php

declare(strict_types=1);

namespace App\Shared\Application\Transaction;

interface TransactionManager
{
    /**
     * Runs the operation in one transaction and persists all changes made inside it.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
