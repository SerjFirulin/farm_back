<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Public;

use App\Seo\Application\Public\PublicLandingPageContents;
use App\Seo\Application\Public\View\PublicNewServersPage;
use App\Seo\Application\Public\View\PublicRateGroupPage;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\RequestLocale;
use App\User\Infrastructure\Security\AuthenticatedUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Lineage 2 rate group pages and the openings page (T-122).
 */
#[Route('/api/v1/games/{slug}', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], format: 'json')]
#[OA\Tag(name: 'Catalog')]
final class LandingPageController extends ApiController
{
    public function __construct(
        private readonly PublicLandingPageContents $pages,
        private readonly RequestLocale $locale,
    ) {
    }

    /**
     * Rate group page. Its servers: GET /games/{slug}/rates/{code}/servers?page=N.
     */
    #[DataResponse(PublicRateGroupPage::class, description: 'name is the short group name for breadcrumbs. The text is plain, not HTML; show it under the list on the first page only. servers_count 0: the group is empty. 404 when the game is not lineage-2, is missing or inactive, or the group is unknown (case-sensitive).')]
    #[Route('/rates/{code}', requirements: ['code' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function rateGroup(string $slug, string $code): JsonResponse
    {
        return $this->data($this->pages->rateGroupPage($slug, $code, $this->locale->current()));
    }

    /**
     * Openings page: visible servers by opening date relative to the Moscow date "today", in four sections in page order
     * (today, next_7_days, later, recently_opened). Sections 1-3 go by opening date and time ascending, recently opened
     * ones descending; a server without time goes after those with it on the same date; then the later added first.
     */
    #[DataResponse(PublicNewServersPage::class, description: 'All four sections are always present, an empty one has servers []. servers_count 0: the page is empty. No pagination, GET parameters are ignored. The text is plain, not HTML. Send a user token or the site_session cookie (optional) to get the liked flag of each server; guests get false. 404 when the game is not lineage-2, is missing or inactive.')]
    #[Route('/new-servers', methods: ['GET'])]
    public function newServers(string $slug, #[CurrentUser] ?AuthenticatedUser $identity = null): JsonResponse
    {
        return $this->data($this->pages->newServersPage($slug, $this->locale->current(), $identity?->userId));
    }
}
