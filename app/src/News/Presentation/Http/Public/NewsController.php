<?php

declare(strict_types=1);

namespace App\News\Presentation\Http\Public;

use App\News\Application\Public\PublicNews;
use App\News\Application\Public\View\PublicNewsItem;
use App\News\Application\Public\View\PublicNewsListItem;
use App\News\Presentation\Http\Request\PublicNewsListQuery;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use App\Shared\Presentation\Http\RequestLocale;
use App\User\Infrastructure\Security\AuthenticatedUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/news', format: 'json')]
#[OA\Tag(name: 'News')]
final class NewsController extends ApiController
{
    public function __construct(
        private readonly PublicNews $news,
        private readonly RequestLocale $locale,
    ) {
    }

    /**
     * Published news without the text, newest first, optionally of one game. With a user token each item tells whether the user has liked it.
     */
    #[ListResponse(PublicNewsListItem::class, 'Send a user token (optional) to get the liked flag. The list has no content: the text is in the single news. ?game={slug} keeps only the news of that game; 404 when the game is missing, switched off or the slug is malformed.')]
    #[Route('', methods: ['GET'])]
    public function list(
        #[CurrentUser] ?AuthenticatedUser $identity = null,
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] PublicNewsListQuery $query = new PublicNewsListQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->news->list($this->locale->current(), $pagination->toPageRequest(), $identity?->userId, $query->game),
            static fn (mixed $item): mixed => $item,
        );
    }

    /**
     * One published news. With a user token it tells whether the user has liked it.
     */
    #[DataResponse(PublicNewsItem::class, description: 'Send a user token (optional) to get the liked flag. 404 when the news is missing or not published.')]
    #[Route('/{id<\d{1,9}>}', methods: ['GET'])]
    public function get(int $id, #[CurrentUser] ?AuthenticatedUser $identity = null): JsonResponse
    {
        return $this->data($this->news->get($id, $this->locale->current(), $identity?->userId));
    }
}
