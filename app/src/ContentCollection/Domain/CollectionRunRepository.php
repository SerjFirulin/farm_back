<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain;

use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\RunStatus;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface CollectionRunRepository
{
    /**
     * Serializes run starts of all processes until the current transaction ends. Call inside a transaction.
     */
    public function lockRunStarts(): void;

    public function findRunning(): ?CollectionRun;

    /**
     * @return list<CollectionRun> running runs that started before the time
     */
    public function findRunningStartedBefore(\DateTimeImmutable $time): array;

    public function findById(int $id): ?CollectionRun;

    /**
     * Writes the run and its sections.
     */
    public function save(CollectionRun $run): void;

    /**
     * Drops whatever a failed section left in the unit of work (reopening it when the failure closed it)
     * and loads the run again.
     */
    public function reload(CollectionRun $run): CollectionRun;

    /**
     * @return Page<CollectionRun> newest first
     */
    public function paginate(PageRequest $request, ?RunStatus $status): Page;

    /**
     * The section of the newest finished run in which the section was executed (ok, skipped or failed).
     */
    public function findLastExecutedSection(string $code): ?CollectionRunSection;

    /**
     * Removes finished runs that started before the time.
     *
     * @return int number of removed runs
     */
    public function removeFinishedStartedBefore(\DateTimeImmutable $time): int;
}
