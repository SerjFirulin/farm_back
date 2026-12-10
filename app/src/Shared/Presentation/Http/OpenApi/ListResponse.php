<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Documents a paginated list in the API contract: {"data": [<model>], "meta": {"page", "per_page", "total"}}.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ListResponse extends OA\Response
{
    /**
     * @param class-string $model
     */
    public function __construct(string $model, string $description = 'OK')
    {
        parent::__construct(
            response: 200,
            description: $description,
            content: new OA\JsonContent(
                required: ['data', 'meta'],
                properties: [
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: $model))),
                    new OA\Property(property: 'meta', required: ['page', 'per_page', 'total'], properties: [
                        new OA\Property(property: 'page', type: 'integer', example: 1),
                        new OA\Property(property: 'per_page', type: 'integer', example: 20),
                        new OA\Property(property: 'total', type: 'integer', example: 135),
                    ], type: 'object'),
                ],
            ),
        );
    }
}
