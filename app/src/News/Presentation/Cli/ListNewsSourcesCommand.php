<?php

declare(strict_types=1);

namespace App\News\Presentation\Cli;

use App\Catalog\Domain\GameRepository;
use App\News\Application\Source\NewsSource;
use App\News\Application\Source\NewsSourceQueries;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Read only (T-140): the links to the originals already used by news of any status, so the content duty skips known news.
 */
#[AsCommand(
    name: 'app:news:sources',
    description: 'Lists all news with a source_url (any status) as JSON. Read only.',
)]
final class ListNewsSourcesCommand extends Command
{
    public function __construct(
        private readonly NewsSourceQueries $sources,
        private readonly GameRepository $games,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('game', null, InputOption::VALUE_REQUIRED, 'Only the news of the game with this slug');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $slug = $input->getOption('game');
        $game = null;

        if (null !== $slug) {
            $game = \is_string($slug) ? $this->games->findBySlug($slug) : null;

            if (null === $game) {
                (new SymfonyStyle($input, $output))->error(\sprintf('Game "%s" is not in the catalog.', \is_string($slug) ? $slug : ''));

                return Command::FAILURE;
            }
        }

        $list = array_map(static fn (NewsSource $source): array => [
            'id' => $source->id,
            'source_url' => $source->sourceUrl,
            'game' => $source->gameSlug,
            'status' => $source->status->value,
            'published_at' => $source->publishedAt?->format(\DATE_ATOM),
        ], $this->sources->withSourceUrl($game));

        $output->writeln(json_encode($list, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }
}
