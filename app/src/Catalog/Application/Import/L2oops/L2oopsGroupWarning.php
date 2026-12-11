<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

/**
 * Imported servers that will not be shown on the site because of the settings of their catalog group.
 */
final readonly class L2oopsGroupWarning
{
    public const string INACTIVE = 'group_inactive';
    public const string LIMIT = 'group_limit_exceeded';

    public function __construct(
        public string $groupCode,
        public string $groupTitle,
        public string $kind,
        public int $hiddenServers,
        public ?int $limit = null,
    ) {
    }

    public function message(): string
    {
        if (self::INACTIVE === $this->kind) {
            return \sprintf('Group "%s" (%s) is switched off: %d new server(s) will not be shown.', $this->groupTitle, $this->groupCode, $this->hiddenServers);
        }

        return \sprintf('Group "%s" (%s) shows at most %d servers: %d new server(s) will not fit.', $this->groupTitle, $this->groupCode, (int) $this->limit, $this->hiddenServers);
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return ['group' => $this->groupCode, 'title' => $this->groupTitle, 'kind' => $this->kind, 'hidden_servers' => $this->hiddenServers, 'limit' => $this->limit];
    }
}
