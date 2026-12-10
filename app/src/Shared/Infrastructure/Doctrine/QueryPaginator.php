<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Doctrine\ORM\QueryBuilder;

final class QueryPaginator
{
    /**
     * The query builder must select a single root entity of type T without to-many fetch joins.
     *
     * @template T of object
     *
     * @param class-string<T> $entityClass
     *
     * @return Page<T>
     */
    public static function paginate(QueryBuilder $queryBuilder, string $entityClass, PageRequest $request): Page
    {
        $rootAlias = $queryBuilder->getRootAliases()[0];

        $total = (int) (clone $queryBuilder)
            ->select(\sprintf('COUNT(%s.id)', $rootAlias))
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult();

        $result = $queryBuilder->setFirstResult($request->offset())->setMaxResults($request->perPage)->getQuery()->getResult();

        if (!\is_array($result)) {
            throw new \LogicException('Paginated query must return a list of entities.');
        }

        $items = [];

        foreach ($result as $item) {
            if (!$item instanceof $entityClass) {
                throw new \LogicException(\sprintf('Expected %s in paginated result.', $entityClass));
            }

            $items[] = $item;
        }

        return new Page($items, $total, $request);
    }
}
