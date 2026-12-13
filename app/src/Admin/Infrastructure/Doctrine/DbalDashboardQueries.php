<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Doctrine;

use App\Admin\Application\Dashboard\DashboardCounts;
use App\Admin\Application\Dashboard\DashboardQueries;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * Read-only counters over the tables of several modules in one round trip.
 */
final readonly class DbalDashboardQueries implements DashboardQueries
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function counts(\DateTimeImmutable $now, bool $withUsers): DashboardCounts
    {
        $row = $this->connection->executeQuery(
            "SELECT
                (SELECT COUNT(*) FROM games) AS games,
                (SELECT COUNT(*) FROM servers) AS servers,
                (SELECT COUNT(*) FROM placements WHERE status = 'active' AND starts_at <= :now AND expires_at > :now) AS active_placements,
                (SELECT COUNT(*) FROM placements WHERE status = 'disabled') AS disabled_placements,
                (SELECT COUNT(*) FROM news) AS news,
                CASE WHEN :with_users THEN (SELECT COUNT(*) FROM users) END AS users,
                (SELECT COUNT(*) FROM feedback_messages WHERE status = 'new') AS new_feedback",
            ['now' => $now, 'with_users' => $withUsers],
            ['now' => Types::DATETIME_IMMUTABLE, 'with_users' => Types::BOOLEAN],
        )->fetchAssociative();

        if (false === $row) {
            throw new \LogicException('Dashboard query returned no row.');
        }

        $count = static function (mixed $value): int {
            if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
                return (int) $value;
            }

            throw new \LogicException('Expected a count.');
        };

        return new DashboardCounts(
            $count($row['games']),
            $count($row['servers']),
            $count($row['active_placements']),
            $count($row['disabled_placements']),
            $count($row['news']),
            $withUsers ? $count($row['users']) : null,
            $count($row['new_feedback']),
        );
    }
}
