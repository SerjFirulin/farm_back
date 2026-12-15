<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Admin;

use App\Admin\Infrastructure\Security\AuthenticatedAdmin;
use App\ContentCollection\Application\CollectionStatus;
use App\ContentCollection\Application\CollectionSwitches;
use App\ContentCollection\Presentation\Http\Request\RunListQuery;
use App\ContentCollection\Presentation\Http\Response\CollectionStateView;
use App\ContentCollection\Presentation\Http\Response\RunDetailsView;
use App\ContentCollection\Presentation\Http\Response\RunView;
use App\Shared\Presentation\Http\ApiController;
use App\Shared\Presentation\Http\OpenApi\DataResponse;
use App\Shared\Presentation\Http\OpenApi\ListResponse;
use App\Shared\Presentation\Http\Request\PaginationQuery;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/**
 * Screen "Сбор контента" (T-165): switches, schedule and run results. Administrator only, like the settings.
 * Changes are POST without a body, so the action log tells enabling from disabling by the path.
 */
#[Route('/api/v1/admin/content-collection', format: 'json')]
#[IsGranted(AuthenticatedAdmin::ROLE_ADMINISTRATOR)]
#[OA\Tag(name: 'Admin: Content collection')]
#[Security(name: 'AdminToken')]
#[Security(name: 'AdminSession')]
final class ContentCollectionAdminController extends ApiController
{
    private const string SECTION_CODE = '[a-z0-9_]{1,32}';

    public function __construct(
        private readonly CollectionStatus $status,
        private readonly CollectionSwitches $switches,
    ) {
    }

    /**
     * The general switch, the schedule and every section with its switch, last and next run.
     */
    #[DataResponse(CollectionStateView::class)]
    #[Route('', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->state();
    }

    /**
     * Turns the whole collection on. Applies from the next run.
     */
    #[DataResponse(CollectionStateView::class)]
    #[Route('/enable', methods: ['POST'])]
    public function enable(): JsonResponse
    {
        $this->switches->changeCollection(true);

        return $this->state();
    }

    /**
     * Turns the whole collection off; section switches are kept. Applies from the next run.
     */
    #[DataResponse(CollectionStateView::class)]
    #[Route('/disable', methods: ['POST'])]
    public function disable(): JsonResponse
    {
        $this->switches->changeCollection(false);

        return $this->state();
    }

    /**
     * Turns a section on. 404 for an unknown section.
     */
    #[DataResponse(CollectionStateView::class)]
    #[Route('/sections/{code}/enable', requirements: ['code' => self::SECTION_CODE], methods: ['POST'])]
    public function enableSection(string $code): JsonResponse
    {
        $this->switches->changeSection($code, true);

        return $this->state();
    }

    /**
     * Turns a section off. 404 for an unknown section.
     */
    #[DataResponse(CollectionStateView::class)]
    #[Route('/sections/{code}/disable', requirements: ['code' => self::SECTION_CODE], methods: ['POST'])]
    public function disableSection(string $code): JsonResponse
    {
        $this->switches->changeSection($code, false);

        return $this->state();
    }

    /**
     * Run results, newest first.
     */
    #[ListResponse(RunView::class)]
    #[Route('/runs', methods: ['GET'])]
    public function runs(
        #[MapQueryString] PaginationQuery $pagination = new PaginationQuery(),
        #[MapQueryString] RunListQuery $query = new RunListQuery(),
    ): JsonResponse {
        return $this->paginated($this->status->runs($pagination->toPageRequest(), $query->status()), RunView::fromRun(...));
    }

    /**
     * One run with its sections and every source record they considered.
     */
    #[DataResponse(RunDetailsView::class)]
    #[Route('/runs/{id<\d+>}', methods: ['GET'])]
    public function run(int $id): JsonResponse
    {
        // skipped_by_reason stays a JSON object when it is empty.
        return $this->json(
            ['data' => RunDetailsView::fromRun($this->status->run($id))],
            context: [AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true],
        );
    }

    private function state(): JsonResponse
    {
        return $this->data(CollectionStateView::fromState($this->status->current()));
    }
}
