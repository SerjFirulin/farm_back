<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Catalog\Domain\Model\ServerProfile;
use App\Catalog\Domain\ServerRepository;
use App\Shared\Domain\LocalizedText;

/**
 * Writes the opening moment and, for a new league, the description of a league card (T-166, document analyst, 4.3).
 * The name, the link, the logo, the VIP mark, the likes, the activity, the attributes and the placement stay as they are.
 * Runs inside the transaction of the caller; the caller clears the cache of the game after it.
 */
final readonly class LeagueCardWriter
{
    public function __construct(
        private ServerRepository $servers,
    ) {
    }

    /**
     * @param string             $openingDate Y-m-d
     * @param string             $openingTime H:i, Moscow time
     * @param LocalizedText|null $description null keeps the current description
     */
    public function write(LeagueCard $card, string $openingDate, string $openingTime, ?LocalizedText $description, \DateTimeImmutable $now): void
    {
        $server = $this->servers->findById($card->serverId) ?? throw new \LogicException(\sprintf('League card #%d is gone.', $card->serverId));

        $profile = new ServerProfile(
            $server->name(),
            $server->url(),
            $description ?? $server->description(),
            $server->likesCount(),
            $server->online(),
            $server->maxOnline(),
            self::moment('Y-m-d', $openingDate),
            self::moment('H:i', $openingTime),
        );

        $server->update($server->template(), $profile, $server->attributes(), $server->isActive(), $now);
        $this->servers->save($server);
    }

    private static function moment(string $format, string $value): \DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat('!'.$format, $value);

        if (false === $moment || $moment->format($format) !== $value) {
            throw new \LogicException(\sprintf('LeagueBlockCheck accepts only %s values.', $format));
        }

        return $moment;
    }
}
