<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * A signal to the administrator that does not change the outcome: of a section (a feed was not read, the AI daily limit
 * is reached) or of a record (the card is not visible). The text is shown as is, the detail in small print.
 */
final readonly class CollectionWarning
{
    public const int DETAIL_MAX_LENGTH = 500;

    public ?string $detail;

    public function __construct(
        public string $code,
        public string $text,
        ?string $detail = null,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $code) || '' === $text) {
            throw new \InvalidArgumentException(\sprintf('Invalid warning "%s".', $code));
        }

        $this->detail = PlainText::cut($detail, self::DETAIL_MAX_LENGTH);
    }

    /**
     * In the run that switched the section off (T-166, Р2); later runs record the section as disabled.
     */
    public static function floodSuspected(): self
    {
        return new self(SectionReason::FLOOD_SUSPECTED, '3 запуска подряд исчерпан лимит: похоже на заливку. Раздел выключен со следующего запуска, проверьте добавленное и включите');
    }

    /**
     * @return array{code: string, text: string, detail: ?string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'text' => $this->text, 'detail' => $this->detail];
    }

    /**
     * @param array{code: string, text: string, detail: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['code'], $data['text'], $data['detail']);
    }
}
