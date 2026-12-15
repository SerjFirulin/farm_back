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

    public function changeCollection(bool $enabled): void
    {
        $this->change(CollectionSwitch::COLLECTION, $enabled);
    }

    /**
     * @throws NotFound when there is no such section
     */
    public function changeSection(string $code, bool $enabled): void
    {
        $this->change($this->sections->get($code)->code(), $enabled);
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
