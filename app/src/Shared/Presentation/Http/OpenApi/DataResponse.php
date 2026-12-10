<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Documents a success response in the API contract: {"data": <model>} or {"data": [<model>]}.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class DataResponse extends OA\Response
{
    /**
     * @param class-string $model
     */
    public function __construct(string $model, int $status = 200, string $description = 'OK', bool $isList = false)
    {
        $data = $isList
            ? new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: $model)))
            : new OA\Property(property: 'data', ref: new Model(type: $model));

        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\JsonContent(required: ['data'], properties: [$data]),
        );
    }
}
