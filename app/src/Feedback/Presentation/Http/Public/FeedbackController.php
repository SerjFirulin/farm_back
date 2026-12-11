<?php

declare(strict_types=1);

namespace App\Feedback\Presentation\Http\Public;

use App\Feedback\Application\SubmitFeedback;
use App\Feedback\Presentation\Http\Request\FeedbackRequest;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\ClientRateLimitKey;
use OpenApi\Attributes as OA;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/feedback', format: 'json')]
#[OA\Tag(name: 'Feedback')]
final class FeedbackController extends ApiController
{
    public function __construct(
        private readonly SubmitFeedback $submitFeedback,
    ) {
    }

    /**
     * Messages with a filled honeypot field get the same answer but are dropped.
     */
    #[OA\Response(response: 202, description: 'Accepted. 429 too_many_requests (5 per hour per IP).', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', properties: [new OA\Property(property: 'accepted', type: 'boolean', example: true)], type: 'object')]))]
    #[Route('', methods: ['POST'])]
    #[RateLimit('feedback', key: new Expression('this.feedbackRateLimitKey(request)'))]
    public function submit(#[MapRequestPayload] FeedbackRequest $request): JsonResponse
    {
        if (!$request->isBot()) {
            $this->submitFeedback->submit($request->email, $request->subject, $request->message);
        }

        return $this->data(['accepted' => true], Response::HTTP_ACCEPTED);
    }

    /**
     * Rate limiter key: one counter per client, the /64 network for IPv6.
     */
    public function feedbackRateLimitKey(Request $request): string
    {
        return ClientRateLimitKey::of($request, 'feedback');
    }
}
