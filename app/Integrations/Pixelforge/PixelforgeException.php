<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

final class PixelforgeException extends RuntimeException
{
    public function __construct(
        public readonly PixelforgeErrorCode $errorCode,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $code = $response->json('error.code');
        $message = $response->json('error.message');
        $retryAfter = $response->header('Retry-After');

        $errorCode = (is_string($code) ? PixelforgeErrorCode::tryFrom($code) : null)
            ?? PixelforgeErrorCode::ProviderError;

        return new self(
            errorCode: $errorCode,
            message: sprintf('Pixelforge %d %s: %s', $response->status(), $errorCode->value, is_string($message) ? $message : 'no message'),
            httpStatus: $response->status(),
            retryAfterSeconds: is_numeric($retryAfter) ? max(0, (int) $retryAfter) : null,
        );
    }

    public static function becauseUnreachable(Throwable $previous): self
    {
        return new self(PixelforgeErrorCode::Unreachable, 'Pixelforge unreachable: '.$previous->getMessage(), previous: $previous);
    }

    public static function becauseNotConfigured(): self
    {
        return new self(PixelforgeErrorCode::InvalidApiKey, 'PIXELFORGE_API_KEY is not set.');
    }

    public static function becauseMalformedResponse(string $what): self
    {
        return new self(PixelforgeErrorCode::ProviderError, "Malformed Pixelforge response: {$what}");
    }

    public function isTransient(): bool
    {
        return $this->errorCode->isTransient();
    }
}
