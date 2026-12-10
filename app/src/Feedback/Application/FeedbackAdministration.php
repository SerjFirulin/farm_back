<?php

declare(strict_types=1);

namespace App\Feedback\Application;

use App\Admin\Domain\AdminRepository;
use App\Feedback\Domain\FeedbackRepository;
use App\Feedback\Domain\Model\FeedbackComment;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Domain\Model\FeedbackStatus;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

final readonly class FeedbackAdministration
{
    public function __construct(
        private FeedbackRepository $messages,
        private AdminRepository $admins,
        private ClockInterface $clock,
    ) {
    }

    public function get(int $id): FeedbackMessage
    {
        return $this->messages->findById($id) ?? throw new NotFound('Feedback message', $id);
    }

    /**
     * @return list<FeedbackComment>
     */
    public function comments(FeedbackMessage $message): array
    {
        return $this->messages->comments($message);
    }

    /**
     * @return Page<FeedbackMessage>
     */
    public function list(PageRequest $request, ?FeedbackStatus $status): Page
    {
        return $this->messages->paginate($request, $status);
    }

    public function changeStatus(int $id, FeedbackStatus $status): FeedbackMessage
    {
        $message = $this->get($id);
        $message->changeStatus($status, $this->clock->now());
        $this->messages->save($message);

        return $message;
    }

    public function comment(int $id, int $adminId, string $text): FeedbackComment
    {
        $comment = new FeedbackComment($this->get($id), $this->admins->findById($adminId), $text, $this->clock->now());
        $this->messages->addComment($comment);

        return $comment;
    }
}
