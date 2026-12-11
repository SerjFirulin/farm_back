<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Request;

use App\Seo\Domain\Model\SeoPageType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * ?page=home | news | game&slug=lineage-2 | chronicle&slug=lineage-2&chronicle=interlude&list_page=2 | news_item&id=5.
 * news&list_page=2 is the second page of the news list.
 * "page" is the page type, so the page number of the chronicle server list or the news list is "list_page".
 */
final readonly class SeoPageQuery
{
    /** Not a SeoPageType: the manual SEO of a single news is stored in the news itself. */
    public const string NEWS_ITEM = 'news_item';

    private const int MAX_ID = 2_147_483_647;

    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(callback: 'pages')]
        public string $page = '',

        #[Assert\Length(max: 100)]
        public ?string $slug = null,

        #[Assert\Range(min: 1, max: self::MAX_ID)]
        public ?int $id = null,

        public ?string $chronicle = null,

        #[Assert\Range(min: 1, max: self::MAX_ID)]
        public int $listPage = 1,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function pages(): array
    {
        return [...SeoPageType::values(), self::NEWS_ITEM];
    }

    public function pageType(): SeoPageType
    {
        return SeoPageType::from($this->page);
    }
}
