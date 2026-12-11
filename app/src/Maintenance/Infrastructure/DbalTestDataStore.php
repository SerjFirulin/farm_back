<?php

declare(strict_types=1);

namespace App\Maintenance\Infrastructure;

use App\Maintenance\Application\CleanupCriteria;
use App\Maintenance\Application\CleanupReport;
use App\Maintenance\Application\TestDataStore;
use App\Shared\Domain\Exception\DomainRuleViolation;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Test data is a record created before the cutoff that is not tied to a kept game.
 * News have no game, so every news created before the cutoff goes.
 * Test games (slug qa-* or test-*, created before the cutoff) go with everything that depends on them.
 * Groups, templates and SEO entries of real games are catalog structure and stay.
 * Never deleted: real games, pages, site settings, admins, feedback, the action log
 * and the content blocks the site reads by code (seo_home, seo_news, seo_game_*).
 */
final readonly class DbalTestDataStore implements TestDataStore
{
    private const array REQUIRED_BLOCK_CODES = ['seo_home', 'seo_news'];

    private const array TEST_GAME_SLUG_PATTERNS = ['qa-%', 'test-%'];

    private const string REQUIRED_BLOCK_CODE_PATTERN = 'seo\_game\_%';

    /**
     * Every column that references media_files; a media file is deleted only when none of them uses it.
     */
    public const array MEDIA_REFERENCES = [
        'games' => 'logo_id',
        'servers' => 'logo_id',
        'news' => 'image_id',
        'cms_content_blocks' => 'image_id',
        'seo_entries' => 'og_image_id',
        'site_settings' => 'og_image_id',
    ];

    private const array KEPT_TABLES = [
        'games', 'servers', 'server_groups', 'placements', 'news', 'cms_content_blocks', 'media_files', 'users', 'admin_users',
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(CleanupCriteria $criteria, bool $commit): CleanupReport
    {
        $this->connection->beginTransaction();

        try {
            $report = $this->delete($criteria);
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        if ($commit) {
            $this->connection->commit();
        } else {
            $this->connection->rollBack();
        }

        return $report;
    }

    private function delete(CleanupCriteria $criteria): CleanupReport
    {
        $cutoff = $criteria->before->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $keptGameIds = $this->keptGameIds($criteria->keptGameSlugs);

        $games = $this->rows(
            'SELECT id, slug AS name, \'\' AS detail FROM games
             WHERE created_at < :cutoff AND id NOT IN (:kept) AND (slug LIKE :first OR slug LIKE :second) ORDER BY id',
            ['cutoff' => $cutoff, 'kept' => $keptGameIds, 'first' => self::TEST_GAME_SLUG_PATTERNS[0], 'second' => self::TEST_GAME_SLUG_PATTERNS[1]],
        );
        $gameIds = $this->rowIds($games);

        $servers = $this->rows(
            'SELECT s.id, s.name AS name, g.slug AS detail FROM servers s JOIN games g ON g.id = s.game_id
             WHERE (s.created_at < :cutoff AND s.game_id NOT IN (:kept)) OR s.game_id IN (:games) ORDER BY s.id',
            ['cutoff' => $cutoff, 'kept' => $keptGameIds, 'games' => $gameIds],
        );
        $groups = $this->rows(
            'SELECT sg.id, sg.code AS name, g.slug AS detail FROM server_groups sg JOIN games g ON g.id = sg.game_id
             WHERE sg.game_id IN (:games) ORDER BY sg.id',
            ['games' => $gameIds],
        );
        $news = $this->rows(
            "SELECT id, COALESCE(title->>'ru', '') AS name, '' AS detail FROM news WHERE created_at < :cutoff ORDER BY id",
            ['cutoff' => $cutoff],
        );
        $blocks = $this->rows(
            'SELECT id, code AS name, \'\' AS detail FROM cms_content_blocks
             WHERE created_at < :cutoff AND code NOT IN (:required) AND code NOT LIKE :required_pattern ORDER BY id',
            ['cutoff' => $cutoff, 'required' => self::REQUIRED_BLOCK_CODES, 'required_pattern' => self::REQUIRED_BLOCK_CODE_PATTERN],
        );
        $userIds = $this->ids('SELECT id FROM users WHERE created_at < :cutoff ORDER BY id', ['cutoff' => $cutoff]);

        $serverIds = $this->rowIds($servers);
        $groupIds = $this->rowIds($groups);
        $newsIds = $this->rowIds($news);

        $likedServerIds = array_values(array_diff(
            $this->idsOf('server_likes', 'server_id', 'user_id', $userIds),
            $serverIds,
        ));
        $likedNewsIds = array_values(array_diff(
            $this->idsOf('news_likes', 'news_id', 'user_id', $userIds),
            $newsIds,
        ));

        $placements = $this->deleteWhere('placements', ['server_id' => $serverIds, 'group_id' => $groupIds]);
        $serverLikes = $this->deleteWhere('server_likes', ['user_id' => $userIds, 'server_id' => $serverIds]);
        $newsLikes = $this->deleteWhere('news_likes', ['user_id' => $userIds, 'news_id' => $newsIds]);
        $this->deleteWhere('user_access_tokens', ['user_id' => $userIds]);
        $this->deleteWhere('users', ['id' => $userIds]);
        $this->deleteWhere('servers', ['id' => $serverIds]);
        $this->deleteWhere('server_groups', ['id' => $groupIds]);
        $templates = $this->deleteWhere('attribute_templates', ['game_id' => $gameIds]);
        $seoEntries = $this->deleteWhere('seo_entries', ['game_id' => $gameIds]);
        $this->deleteWhere('games', ['id' => $gameIds]);
        $this->deleteWhere('news', ['id' => $newsIds]);
        $this->deleteWhere('cms_content_blocks', ['id' => $this->rowIds($blocks)]);

        $this->recountLikes('servers', 'server_likes', 'server_id', $likedServerIds);
        $this->recountLikes('news', 'news_likes', 'news_id', $likedNewsIds);

        $media = $this->rows(
            \sprintf('SELECT m.id, m.path AS name, \'\' AS detail FROM media_files m WHERE m.created_at < :cutoff AND %s ORDER BY m.id', $this->unreferencedCondition()),
            ['cutoff' => $cutoff],
        );
        $this->deleteWhere('media_files', ['id' => $this->rowIds($media)]);

        return new CleanupReport(
            games: array_map($this->label(...), $games),
            servers: array_map($this->label(...), $servers),
            serverGroups: array_map($this->label(...), $groups),
            news: array_map($this->label(...), $news),
            contentBlocks: array_map($this->label(...), $blocks),
            media: array_map($this->label(...), $media),
            mediaPaths: array_column($media, 'name'),
            users: \count($userIds),
            placements: $placements,
            attributeTemplates: $templates,
            seoEntries: $seoEntries,
            serverLikes: $serverLikes,
            newsLikes: $newsLikes,
            kept: $this->keptCounts(),
        );
    }

    /**
     * @param non-empty-list<string> $slugs
     *
     * @return non-empty-list<int>
     */
    private function keptGameIds(array $slugs): array
    {
        $found = $this->connection->fetchAllKeyValue(
            'SELECT slug, id FROM games WHERE slug IN (:slugs)',
            ['slugs' => $slugs],
            ['slugs' => ArrayParameterType::STRING],
        );

        foreach ($slugs as $slug) {
            if (!\array_key_exists($slug, $found)) {
                throw new DomainRuleViolation('kept_game_not_found', \sprintf('Game "%s" does not exist, nothing is protected.', $slug));
            }
        }

        return array_values(array_map(self::toInt(...), $found));
    }

    private function unreferencedCondition(): string
    {
        $conditions = [];

        foreach (self::MEDIA_REFERENCES as $table => $column) {
            $conditions[] = \sprintf('NOT EXISTS (SELECT 1 FROM %1$s WHERE %1$s.%2$s = m.id)', $table, $column);
        }

        return implode(' AND ', $conditions);
    }

    /**
     * @param array<string, scalar|list<scalar>> $params
     *
     * @return list<array{id: int, name: string, detail: string}>
     */
    private function rows(string $sql, array $params): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => self::toInt($row['id']),
                'name' => self::toString($row['name']),
                'detail' => self::toString($row['detail'] ?? ''),
            ],
            $this->connection->fetchAllAssociative($sql, $params, $this->types($params)),
        );
    }

    /**
     * @param array{id: int, name: string, detail: string} $row
     */
    private function label(array $row): string
    {
        if ('' === $row['detail']) {
            return \sprintf('#%d %s', $row['id'], $row['name']);
        }

        return \sprintf('#%d %s (%s)', $row['id'], $row['name'], $row['detail']);
    }

    private static function toInt(mixed $value): int
    {
        if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        throw new \LogicException('Expected an integer from the database.');
    }

    private static function toString(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        throw new \LogicException('Expected a string from the database.');
    }

    /**
     * @param array<string, scalar|list<scalar>> $params
     *
     * @return list<int>
     */
    private function ids(string $sql, array $params): array
    {
        return array_map(self::toInt(...), $this->connection->fetchFirstColumn($sql, $params, $this->types($params)));
    }

    /**
     * @param list<int> $userIds
     *
     * @return list<int>
     */
    private function idsOf(string $table, string $column, string $userColumn, array $userIds): array
    {
        if ([] === $userIds) {
            return [];
        }

        return $this->ids(
            \sprintf('SELECT DISTINCT %s FROM %s WHERE %s IN (:users)', $column, $table, $userColumn),
            ['users' => $userIds],
        );
    }

    /**
     * @param list<array{id: int, name: string, detail: string}> $rows
     *
     * @return list<int>
     */
    private function rowIds(array $rows): array
    {
        return array_column($rows, 'id');
    }

    /**
     * @param array<string, scalar|list<scalar>> $params
     *
     * @return array<string, ArrayParameterType>
     */
    private function types(array $params): array
    {
        $types = [];

        foreach ($params as $name => $value) {
            if (!\is_array($value)) {
                continue;
            }

            $types[$name] = \is_int($value[0] ?? null) ? ArrayParameterType::INTEGER : ArrayParameterType::STRING;
        }

        return $types;
    }

    /**
     * Deletes rows whose column is in the given id list; empty lists are skipped.
     *
     * @param array<string, list<int>> $idsByColumn
     */
    private function deleteWhere(string $table, array $idsByColumn): int
    {
        $conditions = [];
        $params = [];
        $types = [];

        foreach ($idsByColumn as $column => $ids) {
            if ([] === $ids) {
                continue;
            }

            $conditions[] = \sprintf('%1$s IN (:%1$s)', $column);
            $params[$column] = $ids;
            $types[$column] = ArrayParameterType::INTEGER;
        }

        if ([] === $conditions) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE %s', $table, implode(' OR ', $conditions)),
            $params,
            $types,
        );
    }

    /**
     * @param list<int> $ids
     */
    private function recountLikes(string $table, string $likesTable, string $column, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this->connection->executeStatement(
            \sprintf(
                'UPDATE %1$s SET likes_count = (SELECT COUNT(*) FROM %2$s WHERE %2$s.%3$s = %1$s.id) WHERE id IN (:ids)',
                $table,
                $likesTable,
                $column,
            ),
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * @return array<string, int>
     */
    private function keptCounts(): array
    {
        $counts = [];

        foreach (self::KEPT_TABLES as $table) {
            $counts[$table] = self::toInt($this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table)));
        }

        return $counts;
    }
}
