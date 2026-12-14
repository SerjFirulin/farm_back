<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Response;

use App\Catalog\Domain\Attribute\ServerAttributes;
use App\Catalog\Domain\Model\Server;
use App\Media\Application\MediaUrls;
use App\Media\Presentation\Http\Response\MediaReference;

/**
 * Administration view in the same shape as the request, so it can be edited and sent back:
 * template values as [{"key", "value"}] and complete custom attributes.
 *
 * @phpstan-import-type CustomAttributeData from ServerAttributes
 */
final readonly class ServerView
{
    /**
     * @param array<string, string>|null             $description
     * @param list<array{key: string, value: mixed}> $attributes
     * @param list<CustomAttributeData>              $customAttributes
     */
    public function __construct(
        public int $id,
        public int $gameId,
        public ?int $templateId,
        public string $name,
        public string $url,
        public ?array $description,
        public int $likesCount,
        public int $online,
        public ?int $maxOnline,
        public ?string $openingDate,
        public ?string $openingTime,
        public array $attributes,
        public array $customAttributes,
        public bool $isActive,
        /** VIP mark on the site: false for servers added by the CS2 import from monitoringcs2 (T-136). */
        public bool $isVip,
        public ?MediaReference $logo,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromServer(Server $server, MediaUrls $media): self
    {
        $attributes = $server->attributes();
        $values = [];

        foreach ($attributes->values as $key => $value) {
            $values[] = ['key' => $key, 'value' => $value];
        }

        return new self(
            $server->id(),
            $server->game()->id(),
            $server->template()?->id(),
            $server->name(),
            $server->url(),
            $server->description()?->toArray(),
            $server->likesCount(),
            $server->online(),
            $server->maxOnline(),
            $server->openingDate()?->format('Y-m-d'),
            $server->openingTime()?->format('H:i'),
            $values,
            $attributes->custom,
            $server->isActive(),
            $server->isVip(),
            MediaReference::of($server->logo(), $media),
            $server->createdAt(),
            $server->updatedAt(),
        );
    }
}
