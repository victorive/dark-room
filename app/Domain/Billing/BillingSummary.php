<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class BillingSummary
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return array{available: Money, held: Money, spent: Money}
     */
    public function for(User $user): array
    {
        $row = $this->db->selectOne(<<<'SQL'
            SELECT
                COALESCE(SUM(CASE WHEN h.type = 'hold' AND NOT EXISTS (
                    SELECT 1 FROM ledger_entries r WHERE r.generation_id = h.generation_id AND r.type = 'hold_release'
                ) THEN -h.amount_picos END), 0) AS held,
                COALESCE(SUM(CASE WHEN h.type = 'charge' THEN -h.amount_picos END), 0) AS spent
            FROM ledger_entries h
            WHERE h.user_id = ?
            SQL, [$user->id]);

        return [
            'available' => Money::ofPicos($user->balance_picos),
            'held' => Money::ofPicos((int) ($row->held ?? 0)),
            'spent' => Money::ofPicos((int) ($row->spent ?? 0)),
        ];
    }
}
