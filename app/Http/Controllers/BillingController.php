<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Billing\BillingSummary;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\LedgerEntryType;
use App\Domain\Billing\Money;
use App\Http\Requests\Billing\TopUpRequest;
use App\Http\Resources\LedgerEntryResource;
use App\Http\Resources\MoneyFormat;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class BillingController extends Controller
{
    private const int PER_PAGE = 25;

    public function index(Request $request, BillingSummary $billing, #[CurrentUser] User $user): Response
    {
        $type = LedgerEntryType::tryFrom((string) $request->query('type'));

        $entries = $user->ledgerEntries()
            ->with('generation:id,prompt')
            ->when($type, fn ($query) => $query->where('type', $type))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $summary = $billing->for($user);

        return Inertia::render('Billing', [
            'summary' => [
                'available' => MoneyFormat::balance($summary['available']),
                'held' => MoneyFormat::amount($summary['held']),
                'spent' => MoneyFormat::amount($summary['spent']),
            ],
            'type' => $type?->value,
            'types' => array_map(fn (LedgerEntryType $entryType): array => ['value' => $entryType->value, 'label' => $entryType->label()], LedgerEntryType::cases()),
            'packs' => array_map(fn (int $cents): array => [
                'amount_cents' => $cents,
                'label' => Money::ofCents($cents)->format(2),
            ], TopUpRequest::PACKS),
            'idempotencyKey' => (string) Str::uuid(),
            'entries' => LedgerEntryResource::collection($entries),
        ]);
    }

    public function topUp(TopUpRequest $request, Ledger $ledger, #[CurrentUser] User $user): RedirectResponse
    {
        $amount = Money::ofCents($request->integer('amount_cents'));
        $ledger->topUp($user, $amount, (string) $request->string('idempotency_key'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.$amount->format(2).' of credit (demo purchase, no payment taken).']);

        return to_route('billing.index');
    }
}
