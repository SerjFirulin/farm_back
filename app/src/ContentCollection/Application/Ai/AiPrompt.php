<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * One request to the AI service: the constant rules and the task with the source record as data (T-166, contract, 5.1).
 * Neither may contain the key, passwords or data of users and administrators.
 */
final readonly class AiPrompt
{
    public function __construct(
        public string $system,
        public string $user,
    ) {
        if ('' === trim($system) || '' === trim($user)) {
            throw new \InvalidArgumentException('A request to the AI service needs the rules and the task.');
        }
    }
}
