<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Cli;

use App\ContentCollection\Application\CollectionSwitches;
use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\Shared\Application\Exception\NotFound;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:content:switch', description: 'Turns the whole content collection ("all") or one section on or off. Applies from the next run.')]
final class SwitchContentCommand extends Command
{
    public function __construct(
        private readonly CollectionSwitches $switches,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('target', InputArgument::REQUIRED, '"all" or a section code')
            ->addArgument('state', InputArgument::REQUIRED, '"on" or "off"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $target = $input->getArgument('target');
        $state = $input->getArgument('state');

        if (!\is_string($target) || !\in_array($state, ['on', 'off'], true)) {
            $io->error('State must be "on" or "off".');

            return Command::INVALID;
        }

        try {
            if (CollectionSwitch::COLLECTION === $target) {
                $this->switches->changeCollection('on' === $state);
            } else {
                $this->switches->changeSection($target, 'on' === $state);
            }
        } catch (NotFound $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $io->success(\sprintf('Content collection "%s" is %s from the next run.', $target, $state));

        return Command::SUCCESS;
    }
}
