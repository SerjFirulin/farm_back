<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\MonitoringCs2;

/**
 * Checks the answer of GET /api/servers of monitoringcs2.com. The answer is foreign data: every field of every server
 * is checked for its type and length; fields other than id, name, ip, port, mode, country and maxPlayers are ignored.
 * A server with a wrong id, name (empty, too long, with "<" or ">"), address or port is reported as invalid;
 * a wrong mode, country or slots value is dropped.
 */
final class Cs2ServerListParser
{
    public const int NAME_MAX_LENGTH = 255;
    public const int MODE_MAX_LENGTH = 50;
    public const int SLOTS_MAX = 256;

    private const string ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';
    private const string IPV4_PATTERN = '/^\d{1,3}(\.\d{1,3}){3}$/D';
    private const string COUNTRY_PATTERN = '/^[a-z]{2}$/D';

    /**
     * @throws Cs2SourceException when the body is not a JSON list of at most $limit items
     */
    public function parse(string $body, int $limit): Cs2ParseResult
    {
        try {
            $items = json_decode($body, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new Cs2SourceException('The monitoringcs2.com answer is not JSON.', Cs2SourceFailure::InvalidResponse, $e);
        }

        if (!\is_array($items) || !array_is_list($items)) {
            throw new Cs2SourceException('The monitoringcs2.com answer is not a list of servers.', Cs2SourceFailure::InvalidResponse);
        }

        if (\count($items) > $limit) {
            throw new Cs2SourceException(\sprintf('The monitoringcs2.com answer has %d servers, more than the requested %d.', \count($items), $limit), Cs2SourceFailure::InvalidResponse);
        }

        $records = [];
        $invalid = [];
        $order = [];
        foreach ($items as $index => $item) {
            $record = \is_array($item) ? $this->record($item) : null;
            if (null === $record) {
                $id = \is_array($item) && \is_string($item['id'] ?? null) && 1 === preg_match(self::ID_PATTERN, $item['id']) ? $item['id'] : '#'.($index + 1);
                $invalid[] = $id;
                $order[] = $id;

                continue;
            }
            $records[] = $record;
            $order[] = $record->sourceId;
        }

        return new Cs2ParseResult(\count($items), $records, $invalid, $order);
    }

    /**
     * @param array<array-key, mixed> $item
     */
    private function record(array $item): ?Cs2ServerRecord
    {
        $id = $item['id'] ?? null;
        $name = self::cleanString($item['name'] ?? null);
        $ip = $item['ip'] ?? null;
        $port = $item['port'] ?? null;

        if (!\is_string($id) || 1 !== preg_match(self::ID_PATTERN, $id)) {
            return null;
        }
        // Markup in a name is never a real server name; it is shown on the site and in the admin panel.
        if (null === $name || mb_strlen($name) > self::NAME_MAX_LENGTH || 1 === preg_match('/[<>]/', $name)) {
            return null;
        }
        if (!\is_string($ip) || 1 !== preg_match(self::IPV4_PATTERN, $ip) || !self::isPublicIpv4($ip)) {
            return null;
        }
        if (!\is_int($port) || $port < 1 || $port > 65535) {
            return null;
        }

        return new Cs2ServerRecord($id, $name, $ip.':'.$port, $this->modes($item['mode'] ?? null), $this->country($item['country'] ?? null), $this->slots($item['maxPlayers'] ?? null));
    }

    /**
     * @return list<string>
     */
    private function modes(mixed $mode): array
    {
        $mode = self::cleanString($mode);
        if (null === $mode) {
            return [];
        }

        $parts = [];
        foreach (explode('+', $mode) as $part) {
            $part = trim($part);
            // A new mode becomes an option label of the template, shown on the site: markup is dropped (T-165).
            if ('' !== $part && mb_strlen($part) <= self::MODE_MAX_LENGTH && 1 !== preg_match('/[<>]/', $part)) {
                $parts[] = $part;
            }
        }

        return array_values(array_unique($parts));
    }

    private function country(mixed $country): ?string
    {
        return \is_string($country) && 1 === preg_match(self::COUNTRY_PATTERN, $country) ? $country : null;
    }

    private function slots(mixed $slots): ?int
    {
        return \is_int($slots) && $slots >= 1 && $slots <= self::SLOTS_MAX ? $slots : null;
    }

    private static function isPublicIpv4(string $ip): bool
    {
        return false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4 | \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE);
    }

    /**
     * A valid UTF-8 string without control characters and repeated spaces; null when nothing is left.
     */
    private static function cleanString(mixed $value): ?string
    {
        if (!\is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $clean = trim((string) preg_replace(['/[\p{Cc}\p{Cf}\x{2028}\x{2029}]+/u', '/\s+/u'], ['', ' '], $value));

        return '' === $clean ? null : $clean;
    }
}
