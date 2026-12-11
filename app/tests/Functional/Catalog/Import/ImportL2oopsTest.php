<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog\Import;

use App\Catalog\Application\Import\L2oops\L2oopsPageFetcher;
use App\Catalog\Domain\GameRepository;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupDisplayMode;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Catalog\Domain\ServerGroupRepository;
use App\Shared\Domain\LocalizedText;
use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class ImportL2oopsTest extends ApiTestCase
{
    private string $html = '';

    private \DateTimeImmutable $startedAt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startedAt = new \DateTimeImmutable();
        (new Filesystem())->remove((string) static::getContainer()->getParameter('app.import_report_directory'));

        $now = new \DateTimeImmutable();
        $container = static::getContainer();
        $game = new Game('lineage-2', new LocalizedText(['ru' => 'Lineage 2']), 1, true, $now);
        $container->get(GameRepository::class)->save($game);
        foreach (['upcoming', 'opened'] as $code) {
            $container->get(ServerGroupRepository::class)->save(new ServerGroup($game, $code, new LocalizedText(['ru' => $code]), 1, true, null, ServerGroupSortMode::CreatedAt, ServerGroupDisplayMode::List, $now));
        }

        $fetcher = new class($this) implements L2oopsPageFetcher {
            public function __construct(private readonly ImportL2oopsTest $test)
            {
            }

            public function fetchMainPage(): string
            {
                return $this->test->html();
            }
        };
        $container->set(L2oopsPageFetcher::class, $fetcher);
    }

    public function html(): string
    {
        return $this->html;
    }

    public function testPreviewWritesNothing(): void
    {
        $this->html = $this->page([
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
        ]);

        $output = $this->import([]);

        self::assertStringContainsString('Would be added: 1', $output);
        self::assertSame(0, $this->rows('servers'));
        self::assertSame(0, $this->rows('attribute_templates'));
        self::assertSame(0, $this->rows('placements'));
        self::assertDirectoryDoesNotExist((string) static::getContainer()->getParameter('app.import_report_directory'));
    }

    public function testExecuteAddsActiveStandardServersWithPlacements(): void
    {
        $this->html = $this->page([
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
            $this->card(2, 'moon-land.com', 'x15k', 'Interlude+', '-10 days'),
        ]);

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 2', $output);
        self::assertSame(2, $this->rows('servers', 'is_active = true'));
        self::assertSame(1, $this->rows('attribute_templates'));
        self::assertSame(2, $this->rows('placements', "status = 'active' AND type = 'standard' AND position IS NULL"));
        self::assertSame(1, $this->rows('placements p JOIN server_groups g ON g.id = p.group_id', "g.code = 'upcoming'"));
        self::assertSame(1, $this->rows('placements p JOIN server_groups g ON g.id = p.group_id', "g.code = 'opened'"));
        self::assertSame(1, $this->rows('servers', "url = 'https://scryde.game' AND name = 'scryde.game' AND attribute_values = '{\"rates\": \"x1\", \"chronicles\": \"high-five\"}'::jsonb"));
        self::assertSame(1, $this->rows('servers', "url = 'https://moon-land.com' AND attribute_values @> '{\"chronicles\": \"interlude-plus\", \"rates\": \"x15k\"}'::jsonb"));
        self::assertSame(2, $this->rows('servers', "created_at >= '".$this->startedAt->format('Y-m-d H:i:sP')."'"), 'real creation time, later than the cleanup cutoff');
        self::assertFileExists(trim(substr($output, (int) strpos($output, 'Report file: ') + 13)));
    }

    public function testRepeatedRunAddsNothing(): void
    {
        $this->html = $this->page([
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
            $this->card(2, 'moon-land.com', 'x15k', 'Interlude+', '-10 days'),
        ]);

        $this->import(['--execute' => true]);
        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 0', $output);
        self::assertStringContainsString('already_in_catalog: 2', $output);
        self::assertSame(2, $this->rows('servers'));
        self::assertSame(2, $this->rows('placements'));
        self::assertSame(1, $this->rows('attribute_templates'));
    }

    public function testSkipsAnnouncementsWithoutSiteAndDuplicates(): void
    {
        $this->html = $this->page([
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
            $this->card(2, 'SCRYDE.GAME', 'x1', 'High Five', '+12 days'),
            $this->card(3, 'scryde.game', 'x100', 'High Five', '+10 days'),
            $this->card(4, 'forceplay', 'x25', 'Interlude', '-3 days'),
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
        ]);

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 2', $output);
        self::assertStringContainsString('no_site: 1', $output);
        self::assertStringContainsString('duplicate_in_source: 1', $output);
        self::assertSame(2, $this->rows('servers'));
        self::assertSame(0, $this->rows('servers', "name = 'forceplay'"));
    }

    public function testNewChroniclesAndRatesExtendOwnTemplateOnly(): void
    {
        $this->html = $this->page([$this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days')]);
        $this->import(['--execute' => true]);
        $this->html = $this->page([
            $this->card(1, 'scryde.game', 'x1', 'High Five', '+10 days'),
            $this->card(5, 'elmorelab.com', 'x3', 'C3', '+20 days'),
        ]);

        $output = $this->import(['--execute' => true]);

        self::assertStringContainsString('Added: 1', $output);
        self::assertSame(1, $this->rows('attribute_templates'));
        self::assertSame(2, $this->rows('servers'));
        $fields = $this->scalar('SELECT fields FROM attribute_templates');
        self::assertStringContainsString('"value": "c3"', $fields);
        self::assertStringContainsString('"value": "high-five"', $fields);
        self::assertSame(1, substr_count($fields, '"value": "high-five"'));
    }

    /**
     * @param array<string, bool> $options
     */
    private function import(array $options): string
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:import:l2oops'));
        $tester->execute($options);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /**
     * @param list<string> $cards
     */
    private function page(array $cards): string
    {
        return '<html><body><h2>Уже Открылись</h2><ul>'.implode('', $cards).'</ul></body></html>';
    }

    private function card(int $id, string $name, string $rate, string $chronicle, string $when): string
    {
        $date = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->modify($when)->format('Y-m-d');

        return \sprintf(
            '<li><div class="server-card vip"><a href="/api/out?out_id=%d"><div><span>%s</span></div><div>%s</div><div>%s</div><time datetime="%s"></time></a></div></li>',
            $id,
            $name,
            $rate,
            $chronicle,
            $date,
        );
    }

    private function rows(string $table, string $where = 'true'): int
    {
        return (int) $this->scalar(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
    }

    private function scalar(string $sql): string
    {
        $value = $this->connection()->fetchOne($sql);
        self::assertIsScalar($value);

        return (string) $value;
    }
}
