<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Billing\Money;
use App\Domain\Generations\GenerationStatus;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Integrations\Pixelforge\UsageDay;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;

final readonly class ProfitReport
{
    public function __construct(
        private ConnectionInterface $db,
        private PixelforgeClient $client,
        private LoggerInterface $log,
    ) {}

    /**
     * @return array{days: list<array<string, mixed>>, users: list<array<string, mixed>>, totals: array<string, mixed>, provider_available: bool}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->db->table('generations')
            ->leftJoin('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', GenerationStatus::Succeeded->value)
            ->where('generations.completed_at', '>=', $from->startOfDay())
            ->where('generations.completed_at', '<', $to->addDay()->startOfDay())
            ->groupByRaw('1, 2, 3, 4')
            ->orderByRaw('1, 3')
            ->selectRaw("to_char(generations.completed_at, 'YYYY-MM-DD') AS day")
            ->selectRaw('generations.user_id')
            ->selectRaw('users.name')
            ->selectRaw('users.email')
            ->selectRaw('COUNT(*) AS generations')
            ->selectRaw('SUM(generations.charge_picos) AS charged')
            ->selectRaw('SUM(generations.provider_cost_picos) AS provider_cost')
            ->get();

        $usage = $this->providerUsage($from, $to);
        $inFlight = $this->db->table('generations')->whereIn('status', array_map(fn (GenerationStatus $status): string => $status->value, GenerationStatus::inFlight()))->count();

        $days = [];
        $totals = ['generations' => 0, 'charged' => Money::zero(), 'recorded_cost' => Money::zero()];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $day = $date->toDateString();
            $users = [];
            $charged = Money::zero();
            $recorded = Money::zero();
            $count = 0;

            foreach ($rows->where('day', $day) as $row) {
                $userCharged = Money::ofPicos((int) $row->charged);
                $userCost = Money::ofPicos((int) $row->provider_cost);
                $charged = $charged->plus($userCharged);
                $recorded = $recorded->plus($userCost);
                $count += (int) $row->generations;

                $users[] = [
                    'name' => $row->name ?? 'Deleted user',
                    'email' => $row->email,
                    'generations' => (int) $row->generations,
                    'charged' => $userCharged,
                    'provider_cost' => $userCost,
                    'profit' => $userCharged->minus($userCost),
                ];
            }

            $pixelforge = $usage[$day] ?? null;

            $days[] = [
                'date' => $day,
                'generations' => $count,
                'charged' => $charged,
                'recorded_cost' => $recorded,
                'pixelforge_cost' => $pixelforge?->cost,
                'pixelforge_generations' => $pixelforge?->generations,
                'status' => $this->status($pixelforge, $count, $recorded, $day, $inFlight),
                'missing' => $pixelforge === null ? 0 : max(0, $pixelforge->generations - $count),
                'profit' => $charged->minus($recorded),
                'users' => $users,
            ];

            $totals['generations'] += $count;
            $totals['charged'] = $totals['charged']->plus($charged);
            $totals['recorded_cost'] = $totals['recorded_cost']->plus($recorded);
        }

        $totals['profit'] = $totals['charged']->minus($totals['recorded_cost']);
        $totals['margin'] = $this->margin($totals['profit'], $totals['charged']);

        return ['days' => array_reverse($days), 'users' => $this->userTotals($days), 'totals' => $totals, 'provider_available' => $usage !== null];
    }

    /**
     * A gap on today's date that in-flight generations can explain is "settling", not a mismatch.
     */
    private function status(?UsageDay $pixelforge, int $count, Money $recorded, string $day, int $inFlight): ?string
    {
        if ($pixelforge === null) {
            return null;
        }

        if ($pixelforge->generations === $count && $pixelforge->cost->equals($recorded)) {
            return 'matches';
        }

        $missing = $pixelforge->generations - $count;
        $explained = $day === now('UTC')->toDateString()
            && $missing > 0
            && $missing <= $inFlight
            && $pixelforge->cost->isGreaterThanOrEqualTo($recorded);

        return $explained ? 'settling' : 'mismatch';
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @return list<array<string, mixed>>
     */
    private function userTotals(array $days): array
    {
        $users = [];

        foreach ($days as $day) {
            /** @var list<array{name: string, email: ?string, generations: int, charged: Money, provider_cost: Money, profit: Money}> $dayUsers */
            $dayUsers = $day['users'];

            foreach ($dayUsers as $user) {
                $key = $user['email'] ?? 'deleted';
                $users[$key] ??= ['name' => $user['name'], 'email' => $user['email'], 'generations' => 0, 'charged' => Money::zero(), 'provider_cost' => Money::zero(), 'profit' => Money::zero()];
                $users[$key]['generations'] += $user['generations'];
                $users[$key]['charged'] = $users[$key]['charged']->plus($user['charged']);
                $users[$key]['provider_cost'] = $users[$key]['provider_cost']->plus($user['provider_cost']);
                $users[$key]['profit'] = $users[$key]['profit']->plus($user['profit']);
            }
        }

        usort($users, fn (array $a, array $b): int => $b['charged']->picos <=> $a['charged']->picos);

        return $users;
    }

    private function margin(Money $profit, Money $charged): ?string
    {
        if ($charged->isZero()) {
            return null;
        }

        return (string) $profit->toDecimal()->multipliedBy(100)->dividedBy($charged->toDecimal(), 1, RoundingMode::HalfUp).'%';
    }

    /**
     * @return array<string, UsageDay>|null keyed by date; null when Pixelforge cannot be reached
     */
    private function providerUsage(CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        try {
            $usage = [];

            foreach ($this->client->usage($from, $to) as $day) {
                $usage[$day->date] = $day;
            }

            return $usage;
        } catch (PixelforgeException $e) {
            $this->log->warning('Pixelforge usage unavailable for the admin report.', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
