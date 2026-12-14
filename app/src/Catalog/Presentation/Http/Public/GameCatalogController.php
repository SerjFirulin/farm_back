<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Public;

use App\Catalog\Application\Public\PublicCatalog;
use App\Catalog\Application\Public\PublicLandingCatalog;
use App\Catalog\Application\Public\ServerSort;
use App\Catalog\Application\Public\View\Catalog;
use App\Catalog\Application\Public\View\PublicChronicle;
use App\Catalog\Application\Public\View\PublicFilter;
use App\Catalog\Application\Public\View\PublicGame;
use App\Catalog\Application\Public\View\PublicLandingPages;
use App\Catalog\Application\Public\View\PublicServer;
use App\Catalog\Presentation\Http\Request\RateGroupServersQuery;
use App\Catalog\Presentation\Http\Request\ServerSearchQuery;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ApiProblemException;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use App\Shared\Presentation\Http\RequestLocale;
use App\User\Infrastructure\Security\AuthenticatedUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Public catalog. Texts are returned in the Accept-Language language with fallback to the main language.
 */
#[Route('/api/v1/games', format: 'json')]
#[OA\Tag(name: 'Catalog')]
final class GameCatalogController extends ApiController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly PublicCatalog $catalog,
        private readonly PublicLandingCatalog $landing,
        private readonly RequestLocale $locale,
    ) {
    }

    #[DataResponse(PublicGame::class, isList: true)]
    #[Route('', methods: ['GET'])]
    public function games(): JsonResponse
    {
        return $this->data($this->catalog->games($this->locale->current()));
    }

    #[DataResponse(PublicGame::class)]
    #[Route('/{slug}', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function game(string $slug): JsonResponse
    {
        return $this->data($this->catalog->game($slug, $this->locale->current()));
    }

    /**
     * Game page grouped into catalog blocks.
     */
    #[DataResponse(Catalog::class, description: 'servers_total = 0: the game has no visible servers; a game with servers of the community shows an empty server section, a news game its description and news (T-136). Each server has is_vip: show the VIP mark when true. Send a user token or the site_session cookie (optional) to get the liked flag of each server; guests get false.')]
    #[Route('/{slug}/catalog', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function catalog(string $slug, #[CurrentUser] ?AuthenticatedUser $identity = null): JsonResponse
    {
        return $this->data($this->catalog->catalog($slug, $this->locale->current(), $identity?->userId));
    }

    /**
     * Filters of the visible servers: a choice filter with at least two values among them and only the options they have,
     * a yes/no filter when both answers occur. A game without visible servers has none.
     */
    #[DataResponse(PublicFilter::class, description: 'Server search still accepts every option of the templates, also one left out here. 404 when the game is missing or inactive.', isList: true)]
    #[Route('/{slug}/filters', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function filters(string $slug): JsonResponse
    {
        return $this->data($this->catalog->filters($slug, $this->locale->current()));
    }

    /**
     * Chronicles with at least one visible server, for links to chronicle pages.
     */
    #[DataResponse(PublicChronicle::class, description: 'Only chronicles with visible servers. 404 when the game is missing or inactive.', isList: true)]
    #[Route('/{slug}/chronicles', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function chronicles(string $slug): JsonResponse
    {
        return $this->data($this->catalog->chronicles($slug, $this->locale->current()));
    }

    /**
     * Rate group pages and the openings page of the game, for links to them (T-122). Only Lineage 2 has them.
     */
    #[DataResponse(PublicLandingPages::class, description: 'rate_groups: all five groups in page order, empty ones too; link only to those with servers_count > 0. new_servers: servers on the openings page; link when servers_count > 0. A game without these pages: rate_groups [] and new_servers null. 404 when the game is missing or inactive.')]
    #[Route('/{slug}/landing-pages', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function landingPages(string $slug): JsonResponse
    {
        return $this->data($this->landing->landingPages($slug, $this->locale->current()));
    }

    /**
     * Servers of a rate group page, 30 per page: by likes, the most liked first, with equal likes the later added first.
     */
    #[ListResponse(PublicServer::class, 'Other GET parameters are ignored. Send a user token or the site_session cookie (optional) to get the liked flag of each server; guests get false. 404 when the game is not Lineage 2 or is inactive, the group is unknown (case-sensitive), or page >= 2 is after the last page; 422 validation_failed for page outside 1-100000.')]
    #[Route('/{slug}/rates/{code}/servers', requirements: ['slug' => self::SLUG, 'code' => self::SLUG], methods: ['GET'])]
    public function rateGroupServers(
        string $slug,
        string $code,
        #[CurrentUser] ?AuthenticatedUser $identity = null,
        #[MapQueryString] RateGroupServersQuery $query = new RateGroupServersQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->landing->rateGroupServers($slug, $code, $query->page, $this->locale->current(), $identity?->userId),
            static fn (mixed $server): mixed => $server,
        );
    }

    /**
     * Visible servers of the game. Attribute filters are passed as GET parameters: ?chronicles=high-five,interlude&pvp=true.
     */
    #[ListResponse(PublicServer::class, 'Attribute filters from /filters are extra GET parameters: ?chronicles=high-five,interlude&pvp=true. Send a user token or the site_session cookie (optional) to get the liked flag of each server; guests get false. 422 invalid_filters.')]
    #[Route('/{slug}/servers', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function servers(
        string $slug,
        Request $request,
        #[CurrentUser] ?AuthenticatedUser $identity = null,
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ServerSearchQuery $query = new ServerSearchQuery(),
    ): JsonResponse {
        $filters = [];

        foreach ($request->query->all() as $name => $value) {
            if (\in_array($name, ServerSearchQuery::RESERVED, true)) {
                continue;
            }

            if (!\is_string($value)) {
                throw new ApiProblemException(Response::HTTP_BAD_REQUEST, 'invalid_filter_format', \sprintf('Filter "%s" must be a comma-separated string.', $name));
            }

            $filters[(string) $name] = $value;
        }

        return $this->paginated(
            $this->catalog->servers(
                $slug,
                $this->locale->current(),
                $query->search,
                ServerSort::from($query->sort),
                'desc' === $query->order,
                $filters,
                $pagination->toPageRequest(),
                $identity?->userId,
            ),
            static fn (mixed $server): mixed => $server,
        );
    }
}
