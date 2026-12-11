<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

/**
 * Result of one cleanup pass. Entries are human-readable labels; visitors are only counted, their emails are not exposed.
 */
final readonly class CleanupReport
{
    /**
     * @param list<string>       $games
     * @param list<string>       $servers
     * @param list<string>       $serverGroups
     * @param list<string>       $news
     * @param list<string>       $contentBlocks
     * @param list<string>       $media
     * @param list<string>       $mediaPaths    storage paths of the deleted media files
     * @param array<string, int> $kept          rows left per table after the pass
     */
    public function __construct(
        public array $games,
        public array $servers,
        public array $serverGroups,
        public array $news,
        public array $contentBlocks,
        public array $media,
        public array $mediaPaths,
        public int $users,
        public int $placements,
        public int $attributeTemplates,
        public int $seoEntries,
        public int $serverLikes,
        public int $newsLikes,
        public array $kept,
    ) {
    }
}
