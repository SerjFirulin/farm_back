<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Http;

use App\Admin\Application\Dashboard\DashboardCounts;
use App\Admin\Application\Dashboard\DashboardQueries;
use App\Admin\Domain\AdminActionLog;
use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\Admin\Presentation\Http\Request\ActionLogQuery;
use App\Admin\Presentation\Http\Response\ActionLogEntryView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', format: 'json')]
#[OA\Tag(name: 'Admin: Dashboard')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class DashboardController extends ApiController
{
    public function __construct(
        private readonly DashboardQueries $dashboard,
        private readonly AdminActionLog $log,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Counters for the panel home page. `users` is null for editors: the Users section is administrator-only.
     */
    #[DataResponse(DashboardCounts::class)]
    #[Route('/dashboard', methods: ['GET'])]
    #[IsGranted(AuthenticatedAdmin::ROLE_EDITOR)]
    public function dashboard(): JsonResponse
    {
        $withUsers = $this->isGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR);

        return $this->data($this->dashboard->counts($this->clock->now(), $withUsers));
    }

    /**
     * Changes made through the administration API, newest first.
     */
    #[ListResponse(ActionLogEntryView::class)]
    #[Route('/action-log', methods: ['GET'])]
    #[IsGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR)]
    public function actionLog(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] ActionLogQuery $query = new ActionLogQuery(),
    ): JsonResponse {
        return $this->paginated($this->log->paginate($pagination->toPageRequest(), $query->adminId), ActionLogEntryView::fromEntry(...));
    }
}
