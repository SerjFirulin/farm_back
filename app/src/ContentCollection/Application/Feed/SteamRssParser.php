<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Domain\Model\SectionReason;

/**
 * News RSS of a Steam application: "item" with title, guid (the address of the record), pubDate and an HTML description.
 * Only the number of the record is taken from the guid (or the link); the address is built for the feed's application.
 */
final class SteamRssParser
{
    /**
     * @return list<FeedRecord> in the order of the feed
     *
     * @throws FeedSourceException when the body is not an RSS document
     */
    public function parse(SourceFeed $feed, string $xml): array
    {
        if (null === $feed->steamAppId()) {
            throw new \LogicException(\sprintf('Feed "%s" is not a Steam feed.', $feed->value));
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            // No network and no entity substitution: the feed is untrusted.
            $loaded = '' !== trim($xml) && $document->loadXML($xml, \LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded || 'rss' !== $document->documentElement?->localName) {
            throw new FeedSourceException(\sprintf('The feed "%s" is not an RSS document.', $feed->title()), SectionReason::sourceInvalidResponse());
        }

        $records = [];

        foreach ((new \DOMXPath($document))->query('/rss/channel/item') ?: [] as $item) {
            if ($item instanceof \DOMElement) {
                $records[] = $this->record($feed, $item);
            }
        }

        return $records;
    }

    private function record(SourceFeed $feed, \DOMElement $item): FeedRecord
    {
        $number = null;

        foreach ([$this->child($item, 'guid'), $this->child($item, 'link')] as $address) {
            if (null !== $address && 1 === preg_match('~/view/(\d{1,20})(?:[/?#]|$)~', $address, $match)) {
                $number = $match[1];

                break;
            }
        }

        $text = FeedText::fromHtml($this->child($item, 'description') ?? '');
        $title = FeedText::fromPlain($this->child($item, 'title') ?? '')['text'];

        return new FeedRecord(
            $feed,
            null === $number ? null : $feed->recordUrl($number),
            '' === $title ? null : $title,
            $this->publishedAt($this->child($item, 'pubDate')),
            $text['text'],
            $text['truncated'],
        );
    }

    private function child(\DOMElement $item, string $name): ?string
    {
        foreach ($item->childNodes as $node) {
            if ($node instanceof \DOMElement && $name === $node->localName) {
                return $node->textContent;
            }
        }

        return null;
    }

    private function publishedAt(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RSS, trim($value))
            ?: \DateTimeImmutable::createFromFormat('D, d M Y H:i:s T', trim($value));

        return false === $time ? null : $time->setTimezone(new \DateTimeZone('UTC'));
    }
}
