<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Feedback\Application\FeedbackAdministration;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Presentation\Http\Request\FeedbackCommentRequest;
use App\Feedback\Presentation\Http\Request\FeedbackListQuery;
use App\Feedback\Presentation\Http\Request\FeedbackStatusRequest;
use App\Feedback\Presentation\Http\Response\FeedbackMessageView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/feedback', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
#[OA\Tag(name: 'Admin: Feedback')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class FeedbackAdminController extends ApiController
{
    public function __construct(
        private readonly FeedbackAdministration $feedback,
    ) {
    }

    #[ListResponse(FeedbackMessageView::class, 'Comments are not included in lists.')]
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] FeedbackListQuery $query = new FeedbackListQuery(),
    ): JsonResponse {
        return $this->paginated(
            $this->feedback->list($pagination->toPageRequest(), $query->status()),
            static fn (FeedbackMessage $message): FeedbackMessageView => FeedbackMessageView::fromMessage($message),
        );
    }

    /**
     * The message with its internal comments.
     */
    #[DataResponse(FeedbackMessageView::class)]
    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->data($this->detailed($this->feedback->get($id)));
    }

    #[DataResponse(FeedbackMessageView::class)]
    #[Route('/{id<\d+>}/status', methods: ['PUT'])]
    public function changeStatus(int $id, #[MapRequestPayload] FeedbackStatusRequest $request): JsonResponse
    {
        return $this->data($this->detailed($this->feedback->changeStatus($id, $request->status())));
    }

    #[DataResponse(FeedbackMessageView::class, 201, 'The message with all comments.')]
    #[Route('/{id<\d+>}/comments', methods: ['POST'])]
    public function comment(
        int $id,
        #[MapRequestPayload] FeedbackCommentRequest $request,
        #[CurrentUser] AuthenticatedAdmin $identity,
    ): JsonResponse {
        $comment = $this->feedback->comment($id, $identity->adminId, $request->text);

        return $this->data($this->detailed($comment->message()), Response::HTTP_CREATED);
    }

    private function detailed(FeedbackMessage $message): FeedbackMessageView
    {
        return FeedbackMessageView::fromMessage($message, $this->feedback->comments($message));
    }
}
