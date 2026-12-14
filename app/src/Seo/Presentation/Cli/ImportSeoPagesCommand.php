<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Cli;

use App\Seo\Application\Import\LandingSeoImport;
use App\Seo\Application\LandingPageDataException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fills the SEO of the Lineage 2 rate group pages and the openings page from app/data/seo/lineage-2-pages.json and
 * replaces the title, H1 and keywords of the Lineage 2 game page from app/data/seo/lineage-2-game-page.json (T-122).
 * Without --execute nothing is written: the command shows what would be done.
 */
#[AsCommand(name: 'app:import:seo-pages', description: 'Creates the SEO of the Lineage 2 rate group and openings pages and updates the SEO of the Lineage 2 game page (preview without --execute).')]
final class ImportSeoPagesCommand extends Command
{
    public function __construct(
        private readonly LandingSeoImport $import,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('execute', null, InputOption::VALUE_NONE, 'Write the SEO entries. Without it the command only shows the result.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $report = $this->import->run((bool) $input->getOption('execute'));
        } catch (LandingPageDataException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->section(\sprintf('%s: %d page(s)%s', $report->executed ? 'Created' : 'Would be created', \count($report->created), self::listed($report->created)));
        $io->writeln(\sprintf('SEO entry exists, not touched: %d%s', \count($report->existing), self::listed($report->existing)));
        $io->writeln(\sprintf('Game page fields %s: %d%s', $report->executed ? 'updated' : 'to update', \count($report->gamePageChanged), self::listed($report->gamePageChanged)));

        $io->writeln(\sprintf('Game page fields edited in the admin panel, not touched: %d%s', \count($report->gamePageKept), self::listed($report->gamePageKept)));

        if (!$report->executed) {
            $io->note('Preview: nothing was written. Run with --execute to write the SEO entries.');
        } elseif (!$report->hasChanges()) {
            $io->writeln('Nothing was changed.');
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $items
     */
    private static function listed(array $items): string
    {
        return [] === $items ? '' : ' ('.implode(', ', $items).')';
    }
}
