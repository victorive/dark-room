<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Money;
use App\Domain\Reporting\ProfitReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRangeRequest;
use App\Http\Resources\MoneyFormat;
use Inertia\Inertia;
use Inertia\Response;

final class ReportController extends Controller
{
    private const array MONEY_KEYS = ['charged', 'recorded_cost', 'pixelforge_cost', 'profit', 'provider_cost'];

    public function __invoke(ReportRangeRequest $request, ProfitReport $report): Response
    {
        [$from, $to] = $request->range();
        $data = $report->build($from, $to);

        return Inertia::render('admin/Report', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => now('UTC')->toDateString(),
            'providerAvailable' => $data['provider_available'],
            'days' => array_map(fn (array $day): array => [
                ...$this->formatted($day),
                'difference' => $day['pixelforge_cost'] instanceof Money
                    ? MoneyFormat::amount($day['recorded_cost']->minus($day['pixelforge_cost']))
                    : null,
                'users' => array_map(fn (array $user): array => $this->formatted($user), $day['users']),
            ], $data['days']),
            'users' => array_map(fn (array $user): array => $this->formatted($user), $data['users']),
            'totals' => $this->formatted($data['totals']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function formatted(array $row): array
    {
        foreach (self::MONEY_KEYS as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = MoneyFormat::amount($row[$key] instanceof Money ? $row[$key] : null);
            }
        }

        return $row;
    }
}
