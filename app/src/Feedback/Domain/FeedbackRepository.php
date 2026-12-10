<?php

declare(strict_types=1);

namespace App\Feedback\Domain;

use App\Feedback\Domain\Model\FeedbackComment;
use App\Feedback\Domain\Model\FeedbackMessage;
use App\Feedback\Domain\Model\FeedbackStatus;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;

interface FeedbackRepository
{
    public function save(FeedbackMessage $message): void;

    public function addComment(FeedbackComment $comment): void;

    public function findById(int $id): ?FeedbackMessage;

    /**
     * @return list<FeedbackComment> oldest first
     */
    public function comments(FeedbackMessage $message): array;

    /**
     * @return Page<FeedbackMessage> newest first
     */
    public function paginate(PageRequest $request, ?FeedbackStatus $status): Page;

    public function countByStatus(FeedbackStatus $status): int;
}
