<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Section\CollectionSections;
use App\ContentCollection\Domain\CollectionSwitchRepository;
use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\Shared\Application\Exception\NotFound;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The general switch and the switches of sections. They are read at the start of every run,
 * so a change applies from the next run without a restart.
 */
final readonly class CollectionSwitches
{
    public function __construct(
        private CollectionSwitchRepository $switches,
        private CollectionSections $sections,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.content_collection')]
        private LoggerInterface $logger,
    ) {
    }

    public function isCollectionEnabled(): bool
    {
        return $this->switches->findByCode(CollectionSwitch::COLLECTION)?->isEnabled() ?? false;
    }

    public function isSectionEnabled(string $code): bool
    {
        return $this->switches->findByCode($code)?->isEnabled() ?? false;
    }

    /**
     * The switch of a section that switched itself off (T-166, Р2); null when the section is not paused.
     */
    public function pausedSection(string $code): ?CollectionSwitch
    {
        $switch = $this->switches->findByCode($code);

        return null !== $switch && $switch->isPaused() ? $switch : null;
    }

    public function changeCollection(bool $enabled): void
    {
        $this->change(CollectionSwitch::COLLECTION, $enabled);
    }

    /**
     * Switching a section on also lifts its pause.
     *
     * @throws NotFound when there is no such section
     */
    public function changeSection(string $code, bool $enabled): void
    {
        $this->change($this->sections->get($code)->code(), $enabled);
    }

    /**
     * Counts an executed run of the section for the pause; a dry run must not be counted.
     *
     * @return bool whether this run paused the section
     */
    public function countSectionRun(string $code, bool $limitReached, int $runId): bool
    {
        $switch = $this->switches->findByCode($code);

        if (null === $switch) {
            return false;
        }

        $paused = $switch->countRun($limitReached, $runId, $this->clock->now());
        $this->switches->save($switch);

        if ($paused) {
            $this->logger->warning('Content collection section "{code}" is paused by run {run}: its limit was reached in {runs} runs in a row.', [
                'code' => $code,
                'run' => $runId,
                'runs' => CollectionSwitch::RUNS_TO_PAUSE,
            ]);
        }

        return $paused;
    }

    private function change(string $code, bool $enabled): void
    {
        $now = $this->clock->now();
        $switch = $this->switches->findByCode($code);

        if (null === $switch) {
            $switch = new CollectionSwitch($code, $enabled, $now);
        } else {
            $switch->change($enabled, $now);
        }

        $this->switches->save($switch);
        $this->logger->info('Content collection switch "{code}" is {state}.', ['code' => $code, 'state' => $enabled ? 'on' : 'off']);
    }
}
