<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * JSON body read into several request DTOs at once (e.g. {"game_id": 1, ...server fields}).
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class CombinedRequestBody extends OA\RequestBody
{
    /**
     * @param class-string ...$models
     */
    public function __construct(string ...$models)
    {
        parent::__construct(
            required: true,
            content: new OA\JsonContent(allOf: array_map(
                static fn (string $model): OA\Schema => new OA\Schema(ref: new Model(type: $model)),
                array_values($models),
            )),
        );
    }
}
