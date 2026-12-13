<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

/**
 * Outcome of one run. In the preview "changes" are what would be created, in the execute mode what was created.
 */
final readonly class GamesImportReport
{
    public const string GAME = 'game';
    public const string LOGO = 'logo';
    public const string TEMPLATE = 'template';
    public const string GROUP = 'group';
    public const string SEO = 'seo';

    /**
     * @param array<string, list<string>> $changes   game slug => created parts ("game", "logo", "template", "group:new", "seo"); games with nothing to do are absent
     * @param list<string>                $unchanged slugs of the games that are complete already
     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public array $changes,
        public array $unchanged,
    ) {
    }

    public function hasChanges(): bool
    {
        return [] !== $this->changes;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'executed' => $this->executed,
            'changes' => $this->changes,
            'unchanged' => $this->unchanged,
        ];
    }
}
