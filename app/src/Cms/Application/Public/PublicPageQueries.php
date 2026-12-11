<?php

declare(strict_types=1);

namespace App\Cms\Application\Public;

use App\Cms\Domain\Model\Page;
use App\Cms\Domain\PageRepository;

/**
 * Published static pages as domain objects, for modules that need their texts (SEO).
 */
final readonly class PublicPageQueries
{
    public function __construct(private PageRepository $pages)
    {
    }

    public function findPublished(string $slug): ?Page
    {
        return $this->pages->findPublishedBySlug($slug);
    }

    /**
     * @return list<Page> by slug
     */
    public function allPublished(): array
    {
        return $this->pages->allPublished();
    }
}
