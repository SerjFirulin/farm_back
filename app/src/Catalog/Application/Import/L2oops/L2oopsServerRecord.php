<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import\L2oops;

/**
 * Neutral record of one server announced on l2oops.com. All text values are untrusted data of a foreign site.
 */
final readonly class L2oopsServerRecord
{
    /**
     * @param string             $sourceId    numeric id of the announcement on l2oops.com; the link itself is never followed
     * @param string             $name        title as shown in the list, usually the project domain
     * @param string|null        $site        https://<domain> when the title is a domain, otherwise null (the list has no site address)
     * @param string             $rate        rate label as shown, for example "x1200", "x15k", "GVE"
     * @param int|null           $rateValue   numeric multiplier of the label, null for non-numeric labels such as "GVE"
     * @param string             $chronicle   chronicle label as shown, for example "High Five", "Interlude+"
     * @param \DateTimeImmutable $openingDate opening date (the list gives a date without time)
     * @param string             $placement   placement class of the announcement on the source: vip, premium, bs-vip, bs-premium
     * @param bool               $betaTest    the announcement is marked as open beta test
     * @param list<string>       $sections    headings of the list sections where the announcement is shown
     */
    public function __construct(
        public string $sourceId,
        public string $name,
        public ?string $site,
        public string $rate,
        public ?int $rateValue,
        public string $chronicle,
        public \DateTimeImmutable $openingDate,
        public string $placement,
        public bool $betaTest,
        public array $sections,
    ) {
    }
}
