<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Pricing\Markup;
use App\Models\Generation;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;

final readonly class LedgerVerifier
{
    public const string RESULT_KEY = 'ledger.last_verification';

    public function __construct(
        private ConnectionInterface $db,
        private Cache $cache,
    ) {}

    /**
     * @return array{checked_at: string, breaches: list<string>}
     */
    public function verify(): array
    {
        $breaches = [
            ...$this->balancesMatchLedger(),
            ...$this->succeededChargedExactlyOnce(),
            ...$this->terminalHoldsReleased(),
            ...$this->unsuccessfulNeverCharged(),
        ];

        $result = ['checked_at' => now()->toIso8601String(), 'breaches' => $breaches];
        $this->cache->forever(self::RESULT_KEY, $result);

        return $result;
    }

    /**
     * @return list<string>
     */
    private function balancesMatchLedger(): array
    {
        $rows = $this->db->select(<<<'SQL'
            SELECT u.id, u.balance_picos, COALESCE(SUM(l.amount_picos), 0) AS ledger_sum
            FROM users u LEFT JOIN ledger_entries l ON l.user_id = u.id
            GROUP BY u.id, u.balance_picos
            HAVING u.balance_picos <> COALESCE(SUM(l.amount_picos), 0)
            SQL);

        return array_map(fn (array $row): string => "User {$row['id']}: cached balance {$row['balance_picos']} ≠ ledger sum {$row['ledger_sum']} picodollars.", $this->rows($rows));
    }

    /**
     * @return list<string>
     */
    private function succeededChargedExactlyOnce(): array
    {
        $breaches = [];

        Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereNotNull('user_id')
            ->withCount(['ledgerEntries as charge_count' => fn ($query) => $query->where('type', LedgerEntryType::Charge)])
            ->withSum(['ledgerEntries as charged_picos' => fn ($query) => $query->where('type', LedgerEntryType::Charge)], 'amount_picos')
            ->chunkById(500, function ($generations) use (&$breaches): void {
                foreach ($generations as $generation) {
                    $cost = $generation->providerCost ?? Money::zero();
                    $expected = Markup::of($generation->markup)->apply($cost);

                    if ((int) $generation->getAttribute('charge_count') !== 1) {
                        $breaches[] = "Generation {$generation->id}: {$generation->getAttribute('charge_count')} charge entries, expected exactly 1.";
                    } elseif (-(int) $generation->getAttribute('charged_picos') !== $expected->picos || $generation->charge_picos !== $expected->picos) {
                        $breaches[] = "Generation {$generation->id}: charged {$generation->charge_picos}, ledger ".(-(int) $generation->getAttribute('charged_picos'))." but cost × markup = {$expected->picos} picodollars.";
                    }
                }
            });

        return $breaches;
    }

    /**
     * @return list<string>
     */
    private function terminalHoldsReleased(): array
    {
        $rows = $this->db->select(<<<'SQL'
            SELECT g.id FROM generations g
            JOIN ledger_entries h ON h.generation_id = g.id AND h.type = 'hold'
            WHERE g.status IN ('succeeded', 'failed', 'rejected')
              AND NOT EXISTS (SELECT 1 FROM ledger_entries r WHERE r.generation_id = g.id AND r.type = 'hold_release')
            SQL);

        return array_map(fn (array $row): string => "Generation {$row['id']}: finished but its hold was never released.", $this->rows($rows));
    }

    /**
     * @return list<string>
     */
    private function unsuccessfulNeverCharged(): array
    {
        $rows = $this->db->select(<<<'SQL'
            SELECT g.id, g.status FROM generations g
            JOIN ledger_entries c ON c.generation_id = g.id AND c.type = 'charge'
            WHERE g.status <> 'succeeded'
            SQL);

        return array_map(fn (array $row): string => "Generation {$row['id']}: status {$row['status']} but a charge was recorded.", $this->rows($rows));
    }

    /**
     * @param  array<int, mixed>  $rows  raw query rows
     * @return list<array<string, string>>
     */
    private function rows(array $rows): array
    {
        return array_values(array_map(
            fn (mixed $row): array => array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', (array) $row),
            $rows,
        ));
    }
}
