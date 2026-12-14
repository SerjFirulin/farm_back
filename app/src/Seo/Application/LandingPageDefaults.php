<?php

declare(strict_types=1);

namespace App\Seo\Application;

use App\Catalog\Domain\Model\RateGroup;
use App\Shared\Domain\Locale;
use App\Shared\Domain\LocalizedText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Default SEO texts of the Lineage 2 rate group pages and the openings page from app/data/seo/lineage-2-pages.json
 * (T-122, from the SEO requirements). The file maps the page address after the game ("rates/x1", "new-servers") to
 * {"ru": {...}, "en": {...}} with title, description, h1, text_title and text. They fill the SEO entries of the pages
 * once (app:import:seo-pages); the title, description and H1 are also used when the field of the entry is empty.
 */
final readonly class LandingPageDefaults
{
    public const string NEW_SERVERS_PAGE = 'new-servers';

    private const array FIELDS = ['title', 'description', 'h1', 'text_title', 'text'];

    public function __construct(
        #[Autowire(param: 'app.landing_pages_seo_file')]
        private string $file,
    ) {
    }

    public static function rateGroupPage(RateGroup $group): string
    {
        return 'rates/'.$group->value;
    }

    public function rateGroup(RateGroup $group): LandingPageTexts
    {
        return $this->all()[self::rateGroupPage($group)];
    }

    public function newServers(): LandingPageTexts
    {
        return $this->all()[self::NEW_SERVERS_PAGE];
    }

    /**
     * @return array<string, LandingPageTexts> page => texts, every rate group page and the openings page
     *
     * @throws LandingPageDataException when the file is missing or wrong
     */
    public function all(): array
    {
        if (!is_file($this->file) || !is_readable($this->file)) {
            throw new LandingPageDataException(\sprintf('Data file "%s" does not exist.', $this->file));
        }

        try {
            $data = json_decode((string) file_get_contents($this->file), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new LandingPageDataException('The data file is not valid JSON: '.$e->getMessage(), 0, $e);
        }

        if (!\is_array($data)) {
            throw new LandingPageDataException('The data file must be an object of pages.');
        }

        $pages = [...array_map(self::rateGroupPage(...), RateGroup::cases()), self::NEW_SERVERS_PAGE];
        $unknown = array_diff(array_map('strval', array_keys($data)), $pages);

        if ([] !== $unknown) {
            throw new LandingPageDataException(\sprintf('The data file has unknown pages: %s.', implode(', ', $unknown)));
        }

        $texts = [];

        foreach ($pages as $page) {
            $texts[$page] = $this->page($page, $data[$page] ?? null);
        }

        return $texts;
    }

    private function page(string $page, mixed $data): LandingPageTexts
    {
        if (!\is_array($data)) {
            throw new LandingPageDataException(\sprintf('Page "%s" is missing in the data file.', $page));
        }

        $values = [];

        foreach (self::FIELDS as $field) {
            $translations = [];

            foreach (Locale::cases() as $locale) {
                $language = $data[$locale->value] ?? null;
                $text = \is_array($language) ? $language[$field] ?? null : null;

                if (!\is_string($text) || '' === trim($text)) {
                    throw new LandingPageDataException(\sprintf('Page "%s": "%s.%s" must be a non-empty string.', $page, $locale->value, $field));
                }

                $translations[$locale->value] = $text;
            }

            $values[$field] = new LocalizedText($translations);
        }

        return new LandingPageTexts($values['title'], $values['description'], $values['h1'], $values['text_title'], $values['text']);
    }
}
