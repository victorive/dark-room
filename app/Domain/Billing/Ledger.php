<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\BillingFailure;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The only writer of ledger_entries and users.balance_picos. unique(generation_id, type) makes a
 * second hold, release or charge impossible. Lock order: generation row, then user row.
 */
final readonly class Ledger
{
    public function __construct(private ConnectionInterface $db) {}

    public function topUp(User $user, Money $amount, string $idempotencyKey): LedgerEntry
    {
        if ($amount->isNegative() || $amount->isZero()) {
            throw BillingFailure::becauseNonPositiveTopUp($amount);
        }

        $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return $this->db->transaction(fn (): LedgerEntry => $this->post($user->id, null, LedgerEntryType::TopUp, $amount, $idempotencyKey));
        } catch (UniqueConstraintViolationException) {
            return LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    /**
     * @throws BillingFailure when the user cannot afford the maximum charge
     */
    public function hold(Generation $generation, Money $amount): void
    {
        $userId = $this->userIdOf($generation);
        $user = $this->lockUser($userId);

        if ($user->balance->isLessThan($amount)) {
            throw BillingFailure::becauseInsufficientFunds($user->balance, $amount);
        }

        $this->postOnce($userId, $generation->id, LedgerEntryType::Hold, $amount->negated());
    }

    public function releaseHold(Generation $generation): void
    {
        $hold = LedgerEntry::query()
            ->where('generation_id', $generation->id)
            ->where('type', LedgerEntryType::Hold)
            ->first();

        if ($hold === null || $hold->user_id === null) {
            return;
        }

        $this->lockUser($hold->user_id);
        $this->postOnce($hold->user_id, $generation->id, LedgerEntryType::HoldRelease, $hold->amount->negated());
    }

    public function charge(Generation $generation, Money $amount): void
    {
        $userId = $generation->user_id;

        if ($userId === null) {
            return;
        }

        $this->lockUser($userId);
        $this->postOnce($userId, $generation->id, LedgerEntryType::Charge, $amount->negated());
    }

    private function postOnce(int $userId, string $generationId, LedgerEntryType $type, Money $amount): void
    {
        $exists = LedgerEntry::query()
            ->where('generation_id', $generationId)
            ->where('type', $type)
            ->exists();

        if (! $exists) {
            // Callers hold the generation row lock; the unique index is the backstop.
            $this->post($userId, $generationId, $type, $amount, null);
        }
    }

    private function post(int $userId, ?string $generationId, LedgerEntryType $type, Money $amount, ?string $idempotencyKey): LedgerEntry
    {
        $this->lockUser($userId);

        $entry = new LedgerEntry;
        $entry->user_id = $userId;
        $entry->generation_id = $generationId;
        $entry->type = $type;
        $entry->amount_picos = $amount->picos;
        $entry->idempotency_key = $idempotencyKey;
        $entry->save();

        $this->db->update(
            'UPDATE users SET balance_picos = balance_picos + ?, updated_at = now() WHERE id = ?',
            [$amount->picos, $userId],
        );

        return $entry;
    }

    private function lockUser(int $userId): User
    {
        return User::query()->whereKey($userId)->lockForUpdate()->first()
            ?? throw BillingFailure::becauseUserMissing($userId);
    }

    private function userIdOf(Generation $generation): int
    {
        return $generation->user_id ?? throw BillingFailure::becauseUserMissing(0);
    }
}
