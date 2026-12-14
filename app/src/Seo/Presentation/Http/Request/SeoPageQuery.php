<?php

declare(strict_types=1);

namespace App\Seo\Presentation\Http\Request;

use App\Seo\Application\Public\AccountPage;
use App\Seo\Domain\Model\SeoPageType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * ?page=home | news | game&slug=lineage-2 | chronicle&slug=lineage-2&chronicle=interlude&list_page=2 | news_item&id=5 | page&slug=about
 * | forgot_password | reset_password | rate_group&slug=lineage-2&rate_group=x1&list_page=2 | new_servers&slug=lineage-2.
 * news&list_page=2 is the second page of the news list.
 * "page" is the page type, so the page number of the chronicle server list or the news list is "list_page".
 */
final readonly class SeoPageQuery
{
    /** Not a SeoPageType: the manual SEO of a single news is stored in the news itself. */
    public const string NEWS_ITEM = 'news_item';

    /** Not a SeoPageType: static pages have no manual SEO, everything is generated from the page. */
    public const string STATIC_PAGE = 'page';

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

        public ?string $rateGroup = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function pages(): array
    {
        return [
            ...SeoPageType::values(),
            self::NEWS_ITEM,
            self::STATIC_PAGE,
            ...array_map(static fn (AccountPage $page): string => $page->value, AccountPage::cases()),
        ];
    }

    #[Assert\Callback]
    public function validateSlug(ExecutionContextInterface $context): void
    {
        if (self::STATIC_PAGE === $this->page && null === $this->slug) {
            $context->buildViolation('This value should not be blank.')->atPath('slug')->addViolation();
        }
    }

    /**
     * Not a SeoPageType: account service pages have fixed SEO and stay out of the SEO admin and the sitemap.
     */
    public function accountPage(): ?AccountPage
    {
        return AccountPage::tryFrom($this->page);
    }

    public function pageType(): SeoPageType
    {
        return SeoPageType::from($this->page);
    }
}
