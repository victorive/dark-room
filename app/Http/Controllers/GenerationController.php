<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Billing\Exceptions\BillingFailure;
use App\Domain\Generations\GenerationSubmitter;
use App\Http\Requests\Generations\StoreGenerationRequest;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

use function Illuminate\Support\defer;

final class GenerationController extends Controller
{
    public function store(StoreGenerationRequest $request, GenerationSubmitter $submitter, #[CurrentUser] User $user): RedirectResponse
    {
        try {
            $generation = $submitter->open($user, $request->toSpec(), $request->string('request_id')->toString());
        } catch (BillingFailure $e) {
            return back()->withErrors(['balance' => $e->getMessage().' Buy credits to continue.'])->withInput();
        } catch (PixelforgeException $e) {
            report($e);

            return back()->withErrors(['prompt' => 'Pricing is temporarily unavailable, so nothing was submitted. Please try again.'])->withInput();
        }

        // Pixelforge is called after the response; if this process dies first, the reconciler resends.
        if ($generation->wasRecentlyCreated) {
            defer(fn () => $submitter->attempt($generation, allowInlineRetry: true));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation started. Up to '.$generation->maxCharge->format(4).' is held until it finishes.']);

        return to_route('dashboard');
    }
}
