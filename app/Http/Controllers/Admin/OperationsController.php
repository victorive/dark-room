<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\LedgerVerifier;
use App\Domain\Operations\OperationsSnapshot;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class OperationsController extends Controller
{
    public function show(OperationsSnapshot $snapshot): Response
    {
        return Inertia::render('admin/Operations', ['snapshot' => $snapshot->capture()]);
    }

    public function verifyLedger(LedgerVerifier $verifier): RedirectResponse
    {
        $result = $verifier->verify();

        Inertia::flash('toast', $result['breaches'] === []
            ? ['type' => 'success', 'message' => 'Ledger verified: every balance, hold and charge is consistent.']
            : ['type' => 'error', 'message' => count($result['breaches']).' ledger problem(s) found. See the list below.']);

        return to_route('admin.operations');
    }
}
