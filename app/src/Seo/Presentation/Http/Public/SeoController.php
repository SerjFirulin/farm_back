<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Public;

use App\Seo\Application\Public\PublicSeoService;
use App\Seo\Application\Public\View\PublicSeo;
use App\Seo\Domain\Model\SeoPageType;
use App\Seo\Presentation\Http\Request\SeoPageQuery;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\RequestLocale;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * SEO for the frontend. The frontend serves sitemap.xml and robots.txt of its domain from these endpoints.
 */
#[Route('/api/v1/seo')]
#[OA\Tag(name: 'SEO')]
final class SeoController extends ApiController
{
    public function __construct(
        private readonly PublicSeoService $seo,
        private readonly RequestLocale $locale,
    ) {
    }

    #[DataResponse(PublicSeo::class, description: 'A game page is indexed (robots from the manual SEO or index,follow) when the game has visible servers, or a description block seo_game_{slug} in every language and a published news; otherwise robots is noindex,follow and the page is not in the sitemap. 404 when the game is missing or inactive, the game has no such chronicle, the news is missing or not published, or the static page is missing, a draft or has an invalid slug, the game of page=rate_group or new_servers is not lineage-2 or the rate group is unknown; 422 when page=page has no slug. rate_group and new_servers take empty manual fields from the default texts; an empty one is always noindex,follow.')]
    #[Route('', methods: ['GET'], format: 'json')]
    public function page(#[MapQueryString] SeoPageQuery $query): JsonResponse
    {
        if (SeoPageQuery::NEWS_ITEM === $query->page) {
            $newsId = $query->id ?? throw new NotFound('News', '');

            return $this->data($this->seo->newsItemSeo($newsId, $this->locale->current()));
        }

        if (SeoPageQuery::STATIC_PAGE === $query->page) {
            return $this->data($this->seo->staticPageSeo($query->slug ?? '', $this->locale->current()));
        }

        $accountPage = $query->accountPage();

        if (null !== $accountPage) {
            return $this->data($this->seo->accountPageSeo($accountPage, $this->locale->current()));
        }

        if (SeoPageType::Chronicle === $query->pageType()) {
            return $this->data($this->seo->chronicleSeo($query->slug ?? '', $query->chronicle ?? '', $query->listPage, $this->locale->current()));
        }

        if (SeoPageType::RateGroup === $query->pageType()) {
            return $this->data($this->seo->rateGroupSeo($query->slug ?? '', $query->rateGroup ?? '', $query->listPage, $this->locale->current()));
        }

        if (SeoPageType::NewServers === $query->pageType()) {
            return $this->data($this->seo->newServersSeo($query->slug ?? '', $this->locale->current()));
        }

        return $this->data($this->seo->seo($query->pageType(), $query->slug, $this->locale->current(), $query->listPage));
    }

    #[OA\Response(response: 200, description: 'sitemap.xml; 404 until the site URL is set in the settings. lastmod of a game page is the latest change of the game, its news or its visible servers; of a chronicle or rate group page the latest change of its visible servers or its manual SEO; of the openings page also the start of the Moscow day. Empty rate group and openings pages are left out.', content: new OA\MediaType(mediaType: 'application/xml', schema: new OA\Schema(type: 'string')))]
    #[Route('/sitemap.xml', methods: ['GET'], format: 'xml')]
    public function sitemap(): Response
    {
        return new Response($this->seo->sitemap(), Response::HTTP_OK, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    #[OA\Response(response: 200, description: 'robots.txt from the settings, otherwise generated: Disallow of /admin and /api/, Clean-param lines for /{locale}/games/ (search, sort, order, filter keys of active games, utm tags; not page) and Sitemap when the site URL is set.', content: new OA\MediaType(mediaType: 'text/plain', schema: new OA\Schema(type: 'string')))]
    #[Route('/robots.txt', methods: ['GET'], format: 'txt')]
    public function robots(): Response
    {
        return new Response($this->seo->robots(), Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
