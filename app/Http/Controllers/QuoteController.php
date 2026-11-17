<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Generations\GenerationSubmitter;
use App\Http\Requests\Generations\QuoteRequest;
use App\Http\Resources\MoneyFormat;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class QuoteController extends Controller
{
    public function __invoke(QuoteRequest $request, GenerationSubmitter $submitter, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $quote = $submitter->quote($request->toSpec());
        } catch (PixelforgeException $e) {
            report($e);

            return response()->json(['message' => 'Pricing is temporarily unavailable.'], 503);
        }

        return response()->json([
            'expected_charge' => MoneyFormat::amount($quote->expectedCharge),
            'max_charge' => MoneyFormat::amount($quote->maxCharge),
            'balance' => MoneyFormat::balance($user->balance),
            'affordable' => $user->balance->isGreaterThanOrEqualTo($quote->maxCharge),
        ]);
    }
}
