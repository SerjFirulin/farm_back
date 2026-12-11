<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Parses the server lists of the l2oops.com main page.
 *
 * The page is server-rendered: every list entry is a "server-card" block with a link to the redirect
 * "/api/out?out_id=N", the title, rate, chronicle and the opening date. The same announcement is shown
 * in several sections, so records are merged by the source id.
 */
final class L2oopsListParser
{
    private const string OUT_LINK_PREFIX = '/api/out?out_id=';
    private const string DOMAIN_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/iD';
    private const int MAX_NAME_LENGTH = 100;

    /**
     * @throws L2oopsSourceException when the page has no server list at all (the layout has probably changed)
     */
    public function parse(string $html): L2oopsParseResult
    {
        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR);

        /** @var array<string, array{record: L2oopsServerRecord, sections: list<string>}> $bySourceId */
        $bySourceId = [];
        $cardCount = 0;
        $invalid = [];
        $section = '';

        foreach ($document->querySelectorAll('h2, div.server-card') as $node) {
            if ('h2' === $node->localName) {
                $section = $this->text($node);

                continue;
            }

            ++$cardCount;
            $record = $this->parseCard($node, $section);
            if (null === $record) {
                $invalid[] = $this->text($node);

                continue;
            }

            if (isset($bySourceId[$record->sourceId])) {
                $bySourceId[$record->sourceId]['sections'][] = $section;

                continue;
            }
            $bySourceId[$record->sourceId] = ['record' => $record, 'sections' => [$section]];
        }

        if (0 === $cardCount) {
            throw new L2oopsSourceException('The l2oops.com page has no server cards: the layout has changed.');
        }

        $records = [];
        foreach ($bySourceId as $entry) {
            $records[] = $this->withSections($entry['record'], array_values(array_unique($entry['sections'])));
        }

        return new L2oopsParseResult($records, $cardCount, $invalid);
    }

    private function parseCard(Element $card, string $section): ?L2oopsServerRecord
    {
        $link = $card->querySelector('a');
        $href = $link?->getAttribute('href');
        if (null === $link || null === $href || !str_starts_with($href, self::OUT_LINK_PREFIX)) {
            return null;
        }
        $sourceId = substr($href, \strlen(self::OUT_LINK_PREFIX));
        if (!ctype_digit($sourceId)) {
            return null;
        }

        $cells = [];
        foreach ($link->childNodes as $child) {
            if ($child instanceof Element) {
                $cells[] = $child;
            }
        }
        $time = $link->querySelector('time');
        if (\count($cells) < 4 || null === $time) {
            return null;
        }

        $nameSpan = $cells[0]->querySelector('span');
        $name = null === $nameSpan ? '' : $this->text($nameSpan);
        $rate = $this->text($cells[1]);
        $chronicle = $this->text($cells[2]);
        $date = $this->parseDate($time->getAttribute('datetime'));
        if ('' === $name || mb_strlen($name) > self::MAX_NAME_LENGTH || '' === $rate || '' === $chronicle || null === $date) {
            return null;
        }

        return new L2oopsServerRecord(
            sourceId: $sourceId,
            name: $name,
            site: $this->siteFromName($name),
            rate: $rate,
            rateValue: $this->rateValue($rate),
            chronicle: $chronicle,
            openingDate: $date,
            placement: $this->placement($card),
            betaTest: str_contains($this->text($cells[0]), '[ОБТ]'),
            sections: [$section],
        );
    }

    /**
     * @param list<string> $sections
     */
    private function withSections(L2oopsServerRecord $record, array $sections): L2oopsServerRecord
    {
        return new L2oopsServerRecord(
            $record->sourceId,
            $record->name,
            $record->site,
            $record->rate,
            $record->rateValue,
            $record->chronicle,
            $record->openingDate,
            $record->placement,
            $record->betaTest,
            $sections,
        );
    }

    private function siteFromName(string $name): ?string
    {
        if (1 !== preg_match(self::DOMAIN_PATTERN, $name)) {
            return null;
        }

        return 'https://'.strtolower($name);
    }

    private function rateValue(string $rate): ?int
    {
        if (1 !== preg_match('/^x(\d{1,7})(k?)$/iD', $rate, $m)) {
            return null;
        }

        return (int) $m[1] * ('' === $m[2] ? 1 : 1000);
    }

    private function parseDate(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return false === $date || $date->format('Y-m-d') !== $value ? null : $date;
    }

    private function placement(Element $card): string
    {
        foreach (['bs-premium', 'bs-vip', 'super-vip', 'premium', 'vip'] as $class) {
            if ($card->classList->contains($class)) {
                return $class;
            }
        }

        return 'regular';
    }

    private function text(Element $element): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $element->textContent ?? ''));
    }
}
