<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\EntityRef;

final readonly class EntityView
{
    public function __construct(
        public string $type,
        public int $id,
        public string $adminPath,
        public ?SitePathsView $sitePaths,
    ) {
    }

    public static function fromRef(EntityRef $entity): self
    {
        return new self(
            $entity->type,
            $entity->id,
            $entity->adminPath,
            null === $entity->sitePaths ? null : new SitePathsView($entity->sitePaths['ru'], $entity->sitePaths['en']),
        );
    }
}
