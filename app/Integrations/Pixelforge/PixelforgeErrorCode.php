<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

enum PixelforgeErrorCode: string
{
    case InvalidApiKey = 'invalid_api_key';
    case ValidationFailed = 'validation_failed';
    case ContentPolicyViolation = 'content_policy_violation';
    case NotFound = 'not_found';
    case IdempotencyKeyReused = 'idempotency_key_reused';
    case RateLimitExceeded = 'rate_limit_exceeded';
    case ConcurrencyLimitExceeded = 'concurrency_limit_exceeded';
    case DailyLimitExceeded = 'daily_limit_exceeded';
    case Overloaded = 'overloaded';
    case DateRangeTooLong = 'date_range_too_long';
    case ProviderError = 'provider_error';
    case Unreachable = 'unreachable';

    public function isTransient(): bool
    {
        return match ($this) {
            self::RateLimitExceeded,
            self::ConcurrencyLimitExceeded,
            self::Overloaded,
            self::ProviderError,
            self::Unreachable => true,
            default => false,
        };
    }

    public function userMessage(): string
    {
        return match ($this) {
            self::ContentPolicyViolation => 'This prompt isn’t allowed by our content policy.',
            self::ValidationFailed => 'We couldn’t accept these settings. Please adjust them and try again.',
            self::DailyLimitExceeded => 'We’ve reached today’s generation limit. Please try again tomorrow.',
            self::RateLimitExceeded, self::ConcurrencyLimitExceeded => 'We’re busy right now.',
            self::Overloaded, self::ProviderError, self::Unreachable => 'We’re having trouble right now.',
            self::InvalidApiKey => 'Something went wrong on our side.',
            default => 'We couldn’t process this request.',
        };
    }
}
