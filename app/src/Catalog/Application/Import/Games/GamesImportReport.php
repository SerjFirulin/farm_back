<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\Games;

/**
 * Outcome of one run. In the preview "created" and "updated" are what would be done, in the execute mode what was done.
 */
final readonly class GamesImportReport
{
    public const string GAME = 'game';
    public const string LOGO = 'logo';
    public const string TEMPLATE = 'template';
    public const string GROUP = 'group';
    public const string SEO = 'seo';
    public const string DESCRIPTION = 'description';

    /**
     * @param array<string, list<string>> $created   game slug => created parts ("game", "logo", "template", "group:new", "seo", "description"); games with nothing to create are absent
     * @param array<string, list<string>> $updated   game slug => overwritten parts ("logo", "seo", "description"), only with --update
     * @param list<string>                $unchanged slugs of the games with nothing to do
     */
    public function __construct(
        public bool $executed,
        public \DateTimeImmutable $createdAt,
        public array $created,
        public array $updated,
        public array $unchanged,
    ) {
    }

    public function hasChanges(): bool
    {
        return [] !== $this->created || [] !== $this->updated;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'executed' => $this->executed,
            'created' => $this->created,
            'updated' => $this->updated,
            'unchanged' => $this->unchanged,
        ];
    }
}
