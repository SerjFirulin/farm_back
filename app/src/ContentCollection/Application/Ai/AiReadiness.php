<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

use App\ContentCollection\Domain\Model\SectionNotice;
use App\ContentCollection\Domain\Model\SectionResult;

/**
 * Whether a section that needs the AI service can work with the settings of the server (T-166, contract, 2.2, 6.2):
 * wrong settings fail it, no key skips it. In both cases it reads no source and sends nothing.
 */
final class AiReadiness
{
    public static function notice(AiSettings $settings): ?SectionNotice
    {
        if (!$settings->isValid()) {
            return new SectionNotice(AiReasons::configInvalid(), implode(' ', $settings->errors));
        }

        if (!$settings->hasKey()) {
            return new SectionNotice(AiReasons::keyMissing());
        }

        return null;
    }

    /**
     * The result of a section that cannot work; null when it can.
     */
    public static function blockedResult(AiSettings $settings): ?SectionResult
    {
        $notice = self::notice($settings);

        if (null === $notice) {
            return null;
        }

        if (!$settings->isValid()) {
            return SectionResult::failed($notice->reason, $notice->detail);
        }

        return SectionResult::skipped($notice->reason);
    }
}
