<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Doctrine;

use App\Catalog\Application\Public\AttributeFilter;
use App\Catalog\Application\Public\PublicCatalogQueries;
use App\Catalog\Application\Public\ServerCriteria;
use App\Catalog\Application\Public\ServerSort;
use App\Catalog\Domain\Model\AttributeTemplate;
use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\Placement;
use App\Catalog\Domain\Model\PlacementStatus;
use App\Catalog\Domain\Model\PlacementType;
use App\Catalog\Domain\Model\Server;
use App\Catalog\Domain\Model\ServerGroup;
use App\Catalog\Domain\Model\ServerGroupSortMode;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePublicCatalogQueries implements PublicCatalogQueries
{
    /** Sort expressions in priority order, all in the requested direction. */
    private const array SORT_COLUMNS = [
        ServerSort::CreatedAt->value => ['s.created_at'],
        ServerSort::OpeningDate->value => ['s.opening_date', 's.opening_time'],
        ServerSort::LikesCount->value => ['s.likes_count'],
        ServerSort::Online->value => ['s.online'],
        ServerSort::Name->value => ['LOWER(s.name)'],
    ];

    /** Current placements of the server "s" in active groups; uses the parameters :active and :now. */
    private const string CURRENT_PLACEMENTS = 'FROM placements p JOIN server_groups g ON g.id = p.group_id
        WHERE p.server_id = s.id AND p.status = :active AND p.starts_at <= :now AND p.expires_at > :now AND g.is_active = true';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function activeGames(): array
    {
        return $this->entities(Game::class, $this->entityManager->createQueryBuilder()
            ->select('g', 'l')
            ->from(Game::class, 'g')
            ->leftJoin('g.logo', 'l')
            ->where('g.active = true')
            ->orderBy('g.position', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->getQuery()
            ->getResult());
    }

    public function findActiveGame(string $slug): ?Game
    {
        return $this->entityManager->getRepository(Game::class)->findOneBy(['slug' => $slug, 'active' => true]);
    }

    public function activeGroups(Game $game): array
    {
        return $this->entities(ServerGroup::class, $this->entityManager->createQueryBuilder()
            ->select('g')
            ->from(ServerGroup::class, 'g')
            ->where('g.game = :game')
            ->andWhere('g.active = true')
            ->orderBy('g.position', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->setParameter('game', $game)
            ->getQuery()
            ->getResult());
    }

    public function currentPlacements(Game $game, \DateTimeImmutable $now): array
    {
        return $this->entities(Placement::class, $this->entityManager->createQueryBuilder()
            ->select('p', 's', 'g', 't', 'sl')
            ->addSelect('CASE WHEN p.terms.type = :premium THEN 0 ELSE 1 END AS HIDDEN typeOrder')
            ->addSelect(
                'CASE WHEN p.terms.type <> :premium AND g.sortMode IN (:byOpeningAsc, :byOpeningDesc) AND s.profile.openingDate IS NULL
                    THEN 1 ELSE 0 END AS HIDDEN undatedOrder',
            )
            // Days relative to a common date or likes, negated for descending modes: one ascending key serves groups with different modes.
            ->addSelect(
                'CASE WHEN p.terms.type = :premium THEN 0
                    WHEN g.sortMode = :byLikesDesc THEN 0 - s.profile.likesCount
                    WHEN s.profile.openingDate IS NULL THEN 0
                    WHEN g.sortMode = :byOpeningAsc THEN DATE_DIFF(s.profile.openingDate, CURRENT_DATE())
                    WHEN g.sortMode = :byOpeningDesc THEN DATE_DIFF(CURRENT_DATE(), s.profile.openingDate)
                    ELSE 0 END AS HIDDEN sortModeOrder',
            )
            // Within a day: servers without opening time go after those with it, in both directions.
            ->addSelect(
                'CASE WHEN p.terms.type <> :premium AND g.sortMode IN (:byOpeningAsc, :byOpeningDesc) AND s.profile.openingTime IS NULL
                    THEN 1 ELSE 0 END AS HIDDEN untimedOrder',
            )
            ->addSelect(
                'CASE WHEN p.terms.type <> :premium AND g.sortMode = :byOpeningAsc THEN s.profile.openingTime
                    ELSE NULL END AS HIDDEN openingTimeAscOrder',
            )
            ->addSelect(
                'CASE WHEN p.terms.type <> :premium AND g.sortMode = :byOpeningDesc THEN s.profile.openingTime
                    ELSE NULL END AS HIDDEN openingTimeDescOrder',
            )
            ->from(Placement::class, 'p')
            ->join('p.server', 's')
            ->join('p.group', 'g')
            ->leftJoin('s.template', 't')
            ->leftJoin('s.logo', 'sl')
            ->where('g.game = :game')
            ->andWhere('g.active = true')
            ->andWhere('s.active = true')
            ->andWhere('p.status = :active')
            ->andWhere('p.terms.startsAt <= :now')
            ->andWhere('p.terms.expiresAt > :now')
            ->orderBy('g.position', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->addOrderBy('typeOrder', 'ASC')
            ->addOrderBy('p.terms.position', 'ASC')
            ->addOrderBy('undatedOrder', 'ASC')
            ->addOrderBy('sortModeOrder', 'ASC')
            ->addOrderBy('untimedOrder', 'ASC')
            ->addOrderBy('openingTimeAscOrder', 'ASC')
            ->addOrderBy('openingTimeDescOrder', 'DESC')
            ->addOrderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setParameter('game', $game)
            ->setParameter('premium', PlacementType::Premium->value)
            ->setParameter('byOpeningAsc', ServerGroupSortMode::OpeningDateAsc->value)
            ->setParameter('byOpeningDesc', ServerGroupSortMode::OpeningDateDesc->value)
            ->setParameter('byLikesDesc', ServerGroupSortMode::LikesCountDesc->value)
            ->setParameter('active', PlacementStatus::Active->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult());
    }

    public function findVisibleServer(int $id, \DateTimeImmutable $now): ?Server
    {
        $server = $this->entityManager->find(Server::class, $id);

        if (null === $server || !$server->game()->isActive()) {
            return null;
        }

        $visible = $this->visibleServersQuery($server->game(), $now, new ServerCriteria(null, ServerSort::CreatedAt, true, []))
            ->select('1')
            ->andWhere('s.id = :serverId')
            ->setParameter('serverId', $id)
            ->executeQuery()
            ->fetchOne();

        return false === $visible ? null : $server;
    }

    public function searchVisibleServers(Game $game, \DateTimeImmutable $now, ServerCriteria $criteria, PageRequest $request): Page
    {
        $query = $this->visibleServersQuery($game, $now, $criteria);

        $total = self::toInt((clone $query)->select('COUNT(*)')->executeQuery()->fetchOne());

        $idsQuery = (clone $query)->select('s.id');

        foreach (self::SORT_COLUMNS[$criteria->sort->value] as $column) {
            $idsQuery->addOrderBy($column.($criteria->descending ? ' DESC NULLS LAST' : ' ASC NULLS LAST'));
        }

        $ids = $idsQuery
            ->addOrderBy('s.id', $criteria->descending ? 'DESC' : 'ASC')
            ->setFirstResult($request->offset())
            ->setMaxResults($request->perPage)
            ->executeQuery()
            ->fetchFirstColumn();

        return new Page($this->serversInOrder(array_map(self::toInt(...), $ids)), $total, $request);
    }

    public function visibleServersOpeningFrom(Game $game, \DateTimeImmutable $now, \DateTimeImmutable $fromDate): array
    {
        $ids = $this->visibleServersQuery($game, $now, new ServerCriteria(null, ServerSort::CreatedAt, true, []))
            ->select('s.id')
            ->andWhere('s.opening_date >= :fromDate')
            ->setParameter('fromDate', $fromDate->format('Y-m-d'))
            ->orderBy('s.id', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn();

        return $this->serversInOrder(array_map(self::toInt(...), $ids));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Server> in the order of the ids, with templates and logos
     */
    private function serversInOrder(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $byId = [];

        foreach ($this->entities(Server::class, $this->entityManager->createQueryBuilder()
            ->select('s', 't', 'l')
            ->from(Server::class, 's')
            ->leftJoin('s.template', 't')
            ->leftJoin('s.logo', 'l')
            ->where('s.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult()) as $server) {
            $byId[$server->id()] = $server;
        }

        $servers = [];

        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $servers[] = $byId[$id];
            }
        }

        return $servers;
    }

    public function countVisibleServers(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): int
    {
        $criteria = new ServerCriteria(null, ServerSort::CreatedAt, true, null === $filter ? [] : [$filter]);

        return self::toInt($this->visibleServersQuery($game, $now, $criteria)->select('COUNT(*)')->executeQuery()->fetchOne());
    }

    public function visibleAttributeValues(Game $game, \DateTimeImmutable $now): array
    {
        $rows = $this->visibleServersQuery($game, $now, new ServerCriteria(null, ServerSort::CreatedAt, true, []))
            ->select('s.attribute_values')
            ->executeQuery()
            ->fetchFirstColumn();

        $values = [];

        foreach ($rows as $row) {
            if (!\is_string($row)) {
                throw new \LogicException('Expected JSON attribute values from the database.');
            }

            /** @var array<string, mixed>|scalar|null $decoded keys of a JSON object are strings */
            $decoded = json_decode($row, true, 512, \JSON_THROW_ON_ERROR);

            if (!\is_array($decoded)) {
                throw new \LogicException('Attribute values must be a JSON object.');
            }

            $values[] = $decoded;
        }

        return $values;
    }

    public function lastVisibleServerChange(Game $game, \DateTimeImmutable $now, ?AttributeFilter $filter = null): ?\DateTimeImmutable
    {
        $criteria = new ServerCriteria(null, ServerSort::CreatedAt, true, null === $filter ? [] : [$filter]);

        $latest = $this->visibleServersQuery($game, $now, $criteria)
            ->select('MAX(GREATEST(s.updated_at, (SELECT MAX(GREATEST(p.starts_at, p.updated_at)) '.self::CURRENT_PLACEMENTS.')))')
            ->executeQuery()
            ->fetchOne();

        if (!\is_string($latest)) {
            return null;
        }

        return new \DateTimeImmutable($latest, $now->getTimezone());
    }

    public function templates(Game $game): array
    {
        return $this->entities(AttributeTemplate::class, $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(AttributeTemplate::class, 't')
            ->where('t.game = :game')
            ->orderBy('t.id', 'ASC')
            ->setParameter('game', $game)
            ->getQuery()
            ->getResult());
    }

    public function nextVisibilityChange(Game $game, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $next = $this->entityManager->getConnection()->createQueryBuilder()
            ->select('MIN(CASE WHEN p.starts_at > :now THEN p.starts_at ELSE p.expires_at END)')
            ->from('placements', 'p')
            ->join('p', 'server_groups', 'g', 'g.id = p.group_id')
            ->where('g.game_id = :game')
            ->andWhere('p.status = :active')
            ->andWhere('p.expires_at > :now')
            ->setParameter('game', $game->id())
            ->setParameter('active', PlacementStatus::Active->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->executeQuery()
            ->fetchOne();

        if (!\is_string($next)) {
            return null;
        }

        return new \DateTimeImmutable($next, $now->getTimezone());
    }

    private function visibleServersQuery(Game $game, \DateTimeImmutable $now, ServerCriteria $criteria): QueryBuilder
    {
        $query = $this->entityManager->getConnection()->createQueryBuilder()
            ->from('servers', 's')
            ->where('s.game_id = :game')
            ->andWhere('s.is_active = true')
            ->andWhere('EXISTS (SELECT 1 '.self::CURRENT_PLACEMENTS.')')
            ->setParameter('game', $game->id())
            ->setParameter('active', PlacementStatus::Active->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE);

        if (null !== $criteria->search) {
            $query->andWhere('LOWER(s.name) LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($criteria->search), '%_\\').'%');
        }

        foreach ($criteria->filters as $index => $filter) {
            $alternatives = [];

            foreach ($filter->values as $valueIndex => $value) {
                $parameter = \sprintf('filter_%d_%d', $index, $valueIndex);
                $alternatives[] = \sprintf('s.attribute_values @> CAST(:%s AS jsonb)', $parameter);
                $query->setParameter($parameter, json_encode(self::containment($filter, $value), \JSON_THROW_ON_ERROR));
            }

            $query->andWhere('('.implode(' OR ', $alternatives).')');
        }

        return $query;
    }

    /**
     * @return array<string, string|bool|list<string|bool>>
     */
    private static function containment(AttributeFilter $filter, string|bool $value): array
    {
        return [$filter->key => AttributeType::MultiSelect === $filter->type ? [$value] : $value];
    }

    private static function toInt(mixed $value): int
    {
        if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        throw new \LogicException('Expected an integer from the database.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function entities(string $class, mixed $result): array
    {
        if (!\is_array($result)) {
            throw new \LogicException('Query must return a list of entities.');
        }

        $entities = [];

        foreach ($result as $entity) {
            if (!$entity instanceof $class) {
                throw new \LogicException(\sprintf('Expected %s in query result.', $class));
            }

            $entities[] = $entity;
        }

        return $entities;
    }
}
