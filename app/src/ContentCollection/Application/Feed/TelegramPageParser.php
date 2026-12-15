<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Feed;

use App\ContentCollection\Domain\Model\SectionReason;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * The public page of a Telegram channel (t.me/s/<channel>): a post is a block "tgme_widget_message" with "data-post"
 * "<channel>/<number>", the text block and the time of the post. The title of a post is the beginning of its text.
 */
final class TelegramPageParser
{
    public const int TITLE_LENGTH = 100;

    /**
     * @return list<FeedRecord> in the order of the page
     *
     * @throws FeedSourceException when the page has no posts (its layout has probably changed)
     */
    public function parse(SourceFeed $feed, string $html): array
    {
        if (null !== $feed->steamAppId()) {
            throw new \LogicException(\sprintf('Feed "%s" is not a Telegram page.', $feed->value));
        }

        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR);
        $records = [];

        foreach ($document->querySelectorAll('.tgme_widget_message[data-post]') as $post) {
            $records[] = $this->record($feed, $post);
        }

        if ([] === $records) {
            throw new FeedSourceException(\sprintf('The page "%s" has no posts: its layout has changed.', $feed->title()), SectionReason::sourceInvalidResponse());
        }

        return $records;
    }

    private function record(SourceFeed $feed, Element $post): FeedRecord
    {
        $number = null;
        $pattern = '~^'.preg_quote(SourceFeed::TELEGRAM_CHANNEL, '~').'/(\d{1,20})$~iD';

        if (1 === preg_match($pattern, (string) $post->getAttribute('data-post'), $match)) {
            $number = $match[1];
        }

        $textBlock = $post->querySelector('.tgme_widget_message_text.js-message_text') ?? $post->querySelector('.tgme_widget_message_text');
        $text = FeedText::fromHtml(null === $textBlock ? '' : $textBlock->innerHTML);
        $title = mb_substr($text['text'], 0, self::TITLE_LENGTH);

        return new FeedRecord(
            $feed,
            null === $number ? null : $feed->recordUrl($number),
            '' === $title ? null : $title,
            $this->publishedAt($post->querySelector('.tgme_widget_message_date time[datetime]')?->getAttribute('datetime')),
            $text['text'],
            $text['truncated'],
        );
    }

    private function publishedAt(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, trim($value));

        return false === $time ? null : $time->setTimezone(new \DateTimeZone('UTC'));
    }
}
