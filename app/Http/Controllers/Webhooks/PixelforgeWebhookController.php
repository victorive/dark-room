<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Generations\Exceptions\GenerationFailure;
use App\Domain\Generations\WebhookProcessor;
use App\Domain\Operations\WebhookRejections;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Integrations\Pixelforge\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;

final class PixelforgeWebhookController
{
    public function __invoke(Request $request, WebhookSignature $signature, WebhookProcessor $processor, WebhookRejections $rejections, LoggerInterface $log): JsonResponse
    {
        // Verify against the raw bytes, before any JSON decoding.
        $rawBody = $request->getContent();

        $context = [
            'event_id' => $request->header('Pixelforge-Event-Id'),
            'event_type' => $request->header('Pixelforge-Event-Type'),
            'delivery_attempt' => $request->header('Pixelforge-Delivery-Attempt'),
        ];

        if (! $signature->verify($rawBody, $request->header('Pixelforge-Signature'), now()->getTimestamp())) {
            $rejections->record();
            $log->warning('Pixelforge webhook rejected: invalid signature.', $context);

            return response()->json(['error' => 'invalid_signature'], 400);
        }

        try {
            $outcome = $processor->process($rawBody);
        } catch (GenerationFailure|PixelforgeException $e) {
            $rejections->record();
            report($e);

            return response()->json(['error' => 'malformed_event'], 400);
        }

        $log->info('Pixelforge webhook '.$outcome->value.'.', $context);

        return response()->json(['outcome' => $outcome->value]);
    }
}
