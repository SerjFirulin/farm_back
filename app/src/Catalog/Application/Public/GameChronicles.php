<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\Game;

/**
 * Chronicles of a game, by the same rules as the catalog filter "chronicles". Results are not cached here.
 */
final readonly class GameChronicles
{
    public function __construct(
        private PublicCatalogQueries $queries,
        private PublicViewFactory $views,
    ) {
    }

    /**
     * @return list<Chronicle> in the order of template options
     */
    public function all(Game $game): array
    {
        $definition = $this->views->filterDefinitions($this->queries->templates($game))[Chronicle::ATTRIBUTE_KEY] ?? null;

        if (null === $definition) {
            return [];
        }

        $chronicles = [];

        foreach ($definition['options'] as $code => $name) {
            // PHP turns array keys made of digits into integers.
            $chronicles[] = new Chronicle((string) $code, $name, $definition['field']->type);
        }

        return $chronicles;
    }

    public function find(Game $game, string $code): ?Chronicle
    {
        foreach ($this->all($game) as $chronicle) {
            if ($chronicle->code === $code) {
                return $chronicle;
            }
        }

        return null;
    }

    public function countVisibleServers(Game $game, Chronicle $chronicle, \DateTimeImmutable $now): int
    {
        return $this->queries->countVisibleServers($game, $now, self::filter($chronicle));
    }

    /**
     * @see PublicCatalogQueries::lastVisibleServerChange()
     */
    public function lastVisibleServerChange(Game $game, Chronicle $chronicle, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        return $this->queries->lastVisibleServerChange($game, $now, self::filter($chronicle));
    }

    private static function filter(Chronicle $chronicle): AttributeFilter
    {
        return new AttributeFilter(Chronicle::ATTRIBUTE_KEY, $chronicle->attributeType, [$chronicle->code]);
    }
}
