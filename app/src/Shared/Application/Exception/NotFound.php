<?php

declare(strict_types=1);

namespace App\Shared\Application\Exception;

final class NotFound extends \RuntimeException
{
    public function __construct(string $resource, int|string $id)
    {
        parent::__construct(\sprintf('%s "%s" not found.', $resource, $id));
    }
}
