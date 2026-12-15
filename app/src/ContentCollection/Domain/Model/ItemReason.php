<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * Why a source record was not added. Sections add their own reasons (duplicates, invalid data) with the constructor.
 */
final readonly class ItemReason
{
    public const string LIMIT = 'limit';

    public function __construct(
        public string $code,
        public string $text,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $code) || '' === $text) {
            throw new \InvalidArgumentException(\sprintf('Invalid item reason "%s".', $code));
        }
    }

    public static function limit(int $limit): self
    {
        return new self(self::LIMIT, \sprintf('Лимит за запуск (%d) исчерпан, запись будет рассмотрена в следующий запуск', $limit));
    }
}
