<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Model;

use App\Shared\Domain\LocalizedText;

/**
 * Rate group of a server: a range of its "rates" value (T-122). The value is standard when it is "x" followed by
 * a whole number from 1, optionally with "k" for thousands ("x1", "x300", "x15k" = 15 000); such a number falls into
 * exactly one group. Other values ("gve", "x1-5", "x0") belong to no group. The case value is a part of the page address.
 */
enum RateGroup: string
{
    case X1 = 'x1';
    case X2ToX10 = 'x2-x10';
    case X11ToX100 = 'x11-x100';
    case X101ToX9999 = 'x101-x9999';
    case X10kPlus = 'x10k-plus';

    /** Key of the template attribute holding the rates of a server. */
    public const string ATTRIBUTE_KEY = 'rates';

    private const string STANDARD_VALUE = '/^x(\d{1,9})(k?)$/D';

    public static function ofValue(string $value): ?self
    {
        if (1 !== preg_match(self::STANDARD_VALUE, $value, $matches)) {
            return null;
        }

        $rate = (int) $matches[1] * ('k' === $matches[2] ? 1000 : 1);

        return match (true) {
            $rate < 1 => null,
            1 === $rate => self::X1,
            $rate <= 10 => self::X2ToX10,
            $rate <= 100 => self::X11ToX100,
            $rate <= 9999 => self::X101ToX9999,
            default => self::X10kPlus,
        };
    }

    /**
     * Short name of the group for breadcrumbs and links.
     */
    public function name(): LocalizedText
    {
        return new LocalizedText(match ($this) {
            self::X1 => ['ru' => 'Лоурейт x1', 'en' => 'Low Rate x1'],
            self::X2ToX10 => ['ru' => 'Рейты x2–x10', 'en' => 'Rates x2–x10'],
            self::X11ToX100 => ['ru' => 'Рейты x11–x100', 'en' => 'Rates x11–x100'],
            self::X101ToX9999 => ['ru' => 'Хай-рейт x101–x9999', 'en' => 'High Rate x101–x9999'],
            self::X10kPlus => ['ru' => 'Сверхвысокие рейты x10k+', 'en' => 'Super High Rate x10k+'],
        });
    }
}
