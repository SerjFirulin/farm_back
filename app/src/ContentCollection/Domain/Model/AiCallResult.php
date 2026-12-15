<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * How one request to the AI service ended (T-166, contract, 5.4), independent of the provider.
 */
enum AiCallResult: string
{
    /** HTTP 200, the model finished its answer; the text still has to pass the checks of the section. */
    case Answered = 'answered';
    /** HTTP 200, the answer was cut by the limit of output tokens. */
    case Truncated = 'truncated';
    /** HTTP 200, the model refused to answer. */
    case Refused = 'refused';
    /** HTTP 200 with another stop reason, without text or not in the format of the service. */
    case Malformed = 'malformed';
    /** The key was not accepted (401, 403). */
    case AuthFailed = 'auth_failed';
    /** No money or the spending limit of the account (402, billing error, "credit balance"). */
    case Billing = 'billing';
    /** The model of the settings is unknown to the service (404). */
    case ModelUnavailable = 'model_unavailable';
    /** The service rejected this request (400, 413 and other 4xx). */
    case Rejected = 'rejected';
    /** Overloaded or unreachable (429, 5xx, 529, timeout, broken connection, redirect, answer too large); worth one retry. */
    case Unavailable = 'unavailable';

    /**
     * After this answer no more requests are sent in the run, by any section.
     */
    public function stopsCalls(): bool
    {
        return match ($this) {
            self::AuthFailed, self::Billing, self::ModelUnavailable => true,
            default => false,
        };
    }

    /**
     * The service answered about the record itself: the attempt of the record is counted.
     */
    public function countsAttempt(): bool
    {
        return match ($this) {
            self::Answered, self::Truncated, self::Refused, self::Malformed, self::Rejected => true,
            default => false,
        };
    }
}
