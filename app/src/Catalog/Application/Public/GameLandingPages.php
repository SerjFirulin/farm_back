<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public;

use App\Catalog\Domain\Model\AttributeType;
use App\Catalog\Domain\Model\CatalogDay;
use App\Catalog\Domain\Model\Game;
use App\Catalog\Domain\Model\OpeningSection;
use App\Catalog\Domain\Model\RateGroup;
use App\Catalog\Domain\Model\Server;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

/**
 * Rate group pages and the openings page (T-122). They exist only for Lineage 2 and are built from the data of the
 * visible servers on every request, not from catalog groups. Results are not cached here.
 *
 * A server is in a rate group when its "rates" value is an option of a select or multi-select "rates" field of the game
 * templates and RateGroup::ofValue() puts that option into the group; a server with several values is in the group once.
 */
final readonly class GameLandingPages
{
    public const string GAME_SLUG = 'lineage-2';

    public function __construct(
        private PublicCatalogQueries $queries,
    ) {
    }

    public function supports(Game $game): bool
    {
        return self::GAME_SLUG === $game->slug();
    }

    public function countRateGroupServers(Game $game, RateGroup $group, \DateTimeImmutable $now): int
    {
        $filter = $this->rateFilter($game, $group);

        return null === $filter ? 0 : $this->queries->countVisibleServers($game, $now, $filter);
    }

    /**
     * @see PublicCatalogQueries::lastVisibleServerChange()
     */
    public function lastRateGroupServerChange(Game $game, RateGroup $group, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $filter = $this->rateFilter($game, $group);

        return null === $filter ? null : $this->queries->lastVisibleServerChange($game, $now, $filter);
    }

    /**
     * By likes, the most liked first; with equal likes the later added first. Premium placements are not lifted.
     *
     * @return Page<Server>
     */
    public function rateGroupServers(Game $game, RateGroup $group, \DateTimeImmutable $now, PageRequest $request): Page
    {
        $filter = $this->rateFilter($game, $group);

        if (null === $filter) {
            return new Page([], 0, $request);
        }

        return $this->queries->searchVisibleServers($game, $now, new ServerCriteria(null, ServerSort::LikesCount, true, [$filter]), $request);
    }

    /**
     * Visible servers by section of the openings page for the Moscow date of $now, every section in page order.
     * Sections 1-3 go by opening date and time ascending, recently opened ones descending; a server without opening
     * time goes after those with it on the same date; then the later added first.
     *
     * @return array<string, list<Server>> section value => servers
     */
    public function openings(Game $game, \DateTimeImmutable $now): array
    {
        $today = CatalogDay::date($now);
        $sections = [];

        foreach (OpeningSection::cases() as $section) {
            $sections[$section->value] = [];
        }

        foreach ($this->queries->visibleServersOpeningFrom($game, $now, $today->modify(\sprintf('-%d days', OpeningSection::DAYS))) as $server) {
            $openingDate = $server->openingDate();
            $section = null === $openingDate ? null : OpeningSection::of($openingDate, $today);

            if (null !== $section) {
                $sections[$section->value][] = $server;
            }
        }

        foreach ($sections as $code => $servers) {
            $descending = OpeningSection::from($code)->isDescending();
            usort($servers, static fn (Server $a, Server $b): int => self::compareOpenings($a, $b, $descending));
            $sections[$code] = $servers;
        }

        return $sections;
    }

    /**
     * Options of the "rates" field that fall into the group, as a catalog filter; null when there are none.
     * The first select or multi-select "rates" field sets the type, options of fields of the same type are combined.
     */
    private function rateFilter(Game $game, RateGroup $group): ?AttributeFilter
    {
        $type = null;
        $values = [];

        foreach ($this->queries->templates($game) as $template) {
            $field = $template->field(RateGroup::ATTRIBUTE_KEY);

            if (null === $field || !$field->type->hasOptions()) {
                continue;
            }

            $type ??= $field->type;

            if ($type !== $field->type) {
                continue;
            }

            foreach ($field->options as $option) {
                if ($group === RateGroup::ofValue($option->value)) {
                    $values[$option->value] = $option->value;
                }
            }
        }

        if (!$type instanceof AttributeType || [] === $values) {
            return null;
        }

        return new AttributeFilter(RateGroup::ATTRIBUTE_KEY, $type, array_values($values));
    }

    private static function compareOpenings(Server $a, Server $b, bool $descending): int
    {
        $direction = $descending ? -1 : 1;
        $byDate = $direction * ($a->openingDate()?->format('Y-m-d') <=> $b->openingDate()?->format('Y-m-d'));

        if (0 !== $byDate) {
            return $byDate;
        }

        $timeA = $a->openingTime()?->format('H:i');
        $timeB = $b->openingTime()?->format('H:i');

        if ((null === $timeA) !== (null === $timeB)) {
            return null === $timeA ? 1 : -1;
        }

        $byTime = $direction * ($timeA <=> $timeB);

        if (0 !== $byTime) {
            return $byTime;
        }

        return [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()];
    }
}
