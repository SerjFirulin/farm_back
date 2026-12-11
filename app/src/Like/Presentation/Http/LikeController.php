<?php

declare(strict_types=1);

namespace App\Like\Presentation\Http;

use App\Like\Application\LikeNews;
use App\Like\Application\LikeServer;
use App\Like\Presentation\Http\Response\LikeView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ClientRateLimitKey;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\User\Infrastructure\Security\AuthenticatedUser;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1', format: 'json')]
#[IsGranted(AuthenticatedUser::ROLE)]
#[OA\Tag(name: 'Likes')]
#[Security(name: 'UserToken')]
#[Security(name: 'UserSession')]
final class LikeController extends ApiController
{
    public function __construct(
        private readonly LikeServer $likeServer,
        private readonly LikeNews $likeNews,
    ) {
    }

    /**
     * Responds 409 "already_liked" when the user has liked the server before.
     */
    #[DataResponse(LikeView::class, description: '409 already_liked; 404 when the server is not in the catalog.')]
    #[Route('/servers/{id<\d+>}/like', methods: ['POST'])]
    #[RateLimit('likes', key: new Expression('this.likeRateLimitKey(request)'))]
    public function likeServer(int $id, #[CurrentUser] AuthenticatedUser $identity): JsonResponse
    {
        return $this->data(new LikeView($this->likeServer->like($identity->userId, $id)));
    }

    /**
     * Responds 409 "already_liked" when the user has liked the news before.
     */
    #[DataResponse(LikeView::class, description: '409 already_liked; 404 when the news is not published.')]
    #[Route('/news/{id<\d+>}/like', methods: ['POST'])]
    #[RateLimit('likes', key: new Expression('this.likeRateLimitKey(request)'))]
    public function likeNews(int $id, #[CurrentUser] AuthenticatedUser $identity): JsonResponse
    {
        return $this->data(new LikeView($this->likeNews->like($identity->userId, $id)));
    }

    /**
     * Rate limiter key of both like endpoints: one counter per client, the /64 network for IPv6.
     */
    public function likeRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'likes');
    }
}
