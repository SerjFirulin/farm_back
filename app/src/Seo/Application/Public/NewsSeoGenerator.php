<?php

declare(strict_types=1);

namespace App\Seo\Application\Public;

use App\Shared\Domain\Locale;

/**
 * Builds the title, description and keywords of a news item from its texts. All texts and the fixed words
 * are in one language. The rules are described in docs/tz.md, section 11.
 */
final readonly class NewsSeoGenerator
{
    private const int TITLE_LIMIT = 65;
    private const int DESCRIPTION_LIMIT = 160;

    /** A shorter short description is extended with the news text. */
    private const int SUFFICIENT_SHORT_DESCRIPTION = 70;

    private const int KEYWORDS_LIMIT = 255;
    private const int KEYWORDS_MAX_PHRASES = 10;
    private const int KEYWORDS_TITLE_LIMIT = 60;
    private const string KEYWORDS_SEPARATOR = ', ';
    private const int MAX_RATES = 2;

    private const string LINEAGE = '/(?<![\p{L}\p{N}])(lineage\s*(2|ii)|линейдж\p{L}*|l2|la2|л2|ла2)(?![\p{L}\p{N}])/iu';

    /** Essence is case-sensitive: "in essence" is an ordinary English phrase. */
    private const array CHRONICLES = [
        'Lineage 2 Interlude' => '/(?<![\p{L}\p{N}])(interlude|интерлюд\p{L}*)(?![\p{L}\p{N}])/iu',
        'Lineage 2 High Five' => '/(?<![\p{L}\p{N}])(high\s*five|h5|hf|хай\s*файв|хф)(?![\p{L}\p{N}])/iu',
        'Lineage 2 Essence' => '/(?<![\p{L}\p{N}])(Essence|ESSENCE|[Ээ]ссенс\p{L}*)(?![\p{L}\p{N}])/u',
    ];

    /** Latin "x" or Cyrillic "х". */
    private const string RATE = '/(?<![\p{L}\p{N}])[xх](\d{1,6})(?![\p{L}\p{N}])/iu';

    public function generate(string $title, ?string $shortDescription, string $content, Locale $locale): GeneratedNewsSeo
    {
        $titleLine = SeoText::line($title);
        $shortLine = SeoText::line($shortDescription ?? '');
        $text = SeoText::fromBody($content);

        return new GeneratedNewsSeo(
            $this->title($titleLine, $locale),
            $this->description($titleLine, $shortLine, $text, $locale),
            $this->keywords($titleLine, $shortLine, $text, $locale),
        );
    }

    private function title(string $title, Locale $locale): string
    {
        [$newsWord, $endings] = match ($locale) {
            Locale::Ru => ['/новост/iu', [' — новости игровых серверов', ' — новости']],
            Locale::En => ['/(?<![\p{L}\p{N}])news(?![\p{L}\p{N}])/iu', [' — Game Server News', ' — News']],
        };

        if (!$this->contains($newsWord, $title)) {
            foreach ($endings as $ending) {
                if (mb_strlen($title.$ending) <= self::TITLE_LIMIT) {
                    return $title.$ending;
                }
            }
        }

        return SeoText::truncate($title, self::TITLE_LIMIT);
    }

    private function description(string $title, string $shortDescription, string $text, Locale $locale): string
    {
        $description = match (true) {
            '' === $shortDescription && '' === $text => SeoText::sentence($title).match ($locale) {
                Locale::Ru => ' Подробности — в новостях каталога игровых серверов.',
                Locale::En => ' Read the full story in the game server catalog news.',
            },
            '' === $text, mb_strlen($shortDescription) >= self::SUFFICIENT_SHORT_DESCRIPTION => $shortDescription,
            '' === $shortDescription, str_starts_with($text, $shortDescription) => $text,
            default => SeoText::sentence($shortDescription).' '.$text,
        };

        return SeoText::truncate($description, self::DESCRIPTION_LIMIT);
    }

    private function keywords(string $title, string $shortDescription, string $text, Locale $locale): string
    {
        $titlePhrase = SeoText::line(str_replace([',', ';'], ' ', SeoText::truncate($title, self::KEYWORDS_TITLE_LIMIT, '')));

        return $this->joinPhrases([
            $titlePhrase,
            ...$this->lineagePhrases(implode(' | ', [$title, $shortDescription, $text]), $locale),
            ...$this->eventPhrases([$title, $shortDescription], $locale),
            match ($locale) {
                Locale::Ru => 'новости игровых серверов',
                Locale::En => 'game server news',
            },
        ]);
    }

    /**
     * @return list<string> empty when the news is not about Lineage 2
     */
    private function lineagePhrases(string $allTexts, Locale $locale): array
    {
        $chronicles = array_keys(array_filter(self::CHRONICLES, fn (string $pattern): bool => $this->contains($pattern, $allTexts)));
        $isServerOfChronicle = [] !== $chronicles && $this->contains($this->serverPattern($locale), $allTexts);

        if (!$isServerOfChronicle && !$this->contains(self::LINEAGE, $allTexts)) {
            return [];
        }

        preg_match_all(self::RATE, $allTexts, $rates);
        $firstRates = \array_slice(array_unique($rates[1]), 0, self::MAX_RATES);

        return [
            ...match ($locale) {
                Locale::Ru => ['новости Lineage 2', 'новости Л2'],
                Locale::En => ['Lineage 2 news', 'L2 news'],
            },
            ...$chronicles,
            ...array_map(static fn (string $rate): string => 'Lineage 2 x'.$rate, $firstRates),
        ];
    }

    /**
     * An event counts when it is named together with a server in the same field.
     *
     * @param list<string> $fields
     *
     * @return list<string>
     */
    private function eventPhrases(array $fields, Locale $locale): array
    {
        $events = match ($locale) {
            Locale::Ru => [
                'открытие серверов' => '/(?<![\p{L}\p{N}])(откры|запуск|запуст|старт)\p{L}*/iu',
                'обновление серверов' => '/(?<![\p{L}\p{N}])(обновлен|обновил|патч)\p{L}*/iu',
            ],
            Locale::En => [
                'server opening' => '/(?<![\p{L}\p{N}])(open(s|ed|ing)?|launch(es|ed|ing)?|starts?)(?![\p{L}\p{N}])/iu',
                'server update' => '/(?<![\p{L}\p{N}])(updat(e|es|ed|ing)|patch(es|ed)?)(?![\p{L}\p{N}])/iu',
            ],
        };
        $serverFields = array_filter($fields, fn (string $field): bool => $this->contains($this->serverPattern($locale), $field));

        return array_keys(array_filter(
            $events,
            fn (string $pattern): bool => array_any($serverFields, fn (string $field): bool => $this->contains($pattern, $field)),
        ));
    }

    private function serverPattern(Locale $locale): string
    {
        return match ($locale) {
            Locale::Ru => '/(?<![\p{L}\p{N}])сервер\p{L}*/iu',
            Locale::En => '/(?<![\p{L}\p{N}])servers?(?![\p{L}\p{N}])/iu',
        };
    }

    /**
     * The first phrase that does not fit ends the list.
     *
     * @param list<string> $phrases
     */
    private function joinPhrases(array $phrases): string
    {
        $added = [];
        $keywords = '';

        foreach ($phrases as $phrase) {
            $key = mb_strtolower($phrase);

            if ('' === $phrase || \array_key_exists($key, $added)) {
                continue;
            }

            $extended = '' === $keywords ? $phrase : $keywords.self::KEYWORDS_SEPARATOR.$phrase;

            if (self::KEYWORDS_MAX_PHRASES === \count($added) || mb_strlen($extended) > self::KEYWORDS_LIMIT) {
                break;
            }

            $added[$key] = true;
            $keywords = $extended;
        }

        return $keywords;
    }

    private function contains(string $pattern, string $text): bool
    {
        return 1 === preg_match($pattern, $text);
    }
}
