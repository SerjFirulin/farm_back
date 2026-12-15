<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * A catalog record created or found by a section, with the admin screen that opens it
 * and, when it has them, its pages on the site.
 */
final readonly class EntityRef
{
    /**
     * @param array{ru: string, en: string}|null $sitePaths
     */
    public function __construct(
        public string $type,
        public int $id,
        public string $adminPath,
        public ?array $sitePaths = null,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $type) || $id <= 0 || !str_starts_with($adminPath, '/admin/')) {
            throw new \InvalidArgumentException(\sprintf('Invalid entity reference "%s" #%d.', $type, $id));
        }

        foreach ($sitePaths ?? [] as $path) {
            if (1 !== preg_match('~^/(ru|en)/[a-z0-9/_-]+$~D', $path)) {
                throw new \InvalidArgumentException(\sprintf('Invalid site path of the entity "%s" #%d.', $type, $id));
            }
        }
    }

    public static function server(int $id): self
    {
        return new self('server', $id, '/admin/servers?id='.$id);
    }
}
