<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Ai\AiSettingsProvider;
use App\ContentCollection\Application\Ai\AiState;
use App\ContentCollection\Application\Ai\ContentAi;
use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\CollectionSections;
use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\RunStatus;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Read side of content collection: switches, schedule and run results.
 */
final readonly class CollectionStatus
{
    public function __construct(
        private CollectionSections $sections,
        private CollectionSwitches $switches,
        private CollectionRunRepository $runs,
        private AiSettingsProvider $aiSettings,
        private ContentAi $ai,
        private ClockInterface $clock,
    ) {
    }

    public function current(): CollectionState
    {
        $now = $this->clock->now();
        $enabled = $this->switches->isCollectionEnabled();
        $nextRunAt = $enabled ? CollectionSchedule::nextRunAfter($now) : null;
        $running = $this->runs->findRunning();

        // A run older than the abandon limit is dead even before the next start marks it.
        if (null !== $running && $running->startedAt() < $now->sub(new \DateInterval(CollectionRun::ABANDON_AFTER))) {
            $running = null;
        }

        return new CollectionState(
            $enabled,
            $nextRunAt,
            $running,
            AiState::of($this->aiSettings->settings(), $this->ai->callsToday()),
            array_map(function (CollectionSection $section) use ($nextRunAt): SectionState {
                $sectionEnabled = $this->switches->isSectionEnabled($section->code());

                return new SectionState(
                    $section,
                    $sectionEnabled,
                    $sectionEnabled ? $nextRunAt : null,
                    $this->runs->findLastExecutedSection($section->code()),
                    $this->switches->pausedSection($section->code()),
                    $section->notice(),
                );
            }, $this->sections->all()),
        );
    }

    /**
     * @return Page<CollectionRun> newest first
     */
    public function runs(PageRequest $request, ?RunStatus $status): Page
    {
        return $this->runs->paginate($request, $status);
    }

    /**
     * @throws NotFound
     */
    public function run(int $id): CollectionRun
    {
        return $this->runs->findById($id) ?? throw new NotFound('Content collection run', $id);
    }
}
