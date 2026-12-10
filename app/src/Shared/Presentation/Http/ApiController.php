<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Domain\Pagination\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Success body contract: {"data": ...}; lists add {"meta": {"page", "per_page", "total"}}.
 */
abstract class ApiController extends AbstractController
{
    protected function data(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return $this->json(['data' => $data], $status);
    }

    /**
     * @template T
     *
     * @param Page<T>            $page
     * @param callable(T): mixed $view
     */
    protected function paginated(Page $page, callable $view): JsonResponse
    {
        return $this->json([
            'data' => array_map($view, $page->items),
            'meta' => [
                'page' => $page->request->page,
                'per_page' => $page->request->perPage,
                'total' => $page->total,
            ],
        ]);
    }

    protected function noContent(): Response
    {
        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
