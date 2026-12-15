<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\SectionNotice;
use OpenApi\Attributes as OA;

/**
 * What keeps the section from working, known without a run (T-166, contract, 3.1).
 */
final readonly class SectionNoticeView
{
    public function __construct(
        #[OA\Property(enum: ['ai_key_missing', 'ai_config_invalid'])]
        public string $reason,
        public string $reasonText,
        #[OA\Property(description: 'Names of the wrong variables and their rules, never their values')]
        public ?string $detail,
    ) {
    }

    public static function fromNotice(SectionNotice $notice): self
    {
        return new self($notice->reason->code, $notice->reason->text, $notice->detail);
    }
}
