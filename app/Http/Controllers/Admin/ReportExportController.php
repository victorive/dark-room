<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Money;
use App\Domain\Reporting\ProfitReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRangeRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportExportController extends Controller
{
    public function __invoke(ReportRangeRequest $request, ProfitReport $report): StreamedResponse
    {
        [$from, $to] = $request->range();
        $data = $report->build($from, $to);

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'wb') ?: throw new \RuntimeException('Cannot open the output stream.');
            fputcsv($out, ['date', 'user_name', 'user_email', 'generations', 'charged_usd', 'provider_cost_usd', 'pixelforge_reported_cost_usd', 'profit_usd', 'reconciled']);

            foreach ($data['days'] as $day) {
                fputcsv($out, [
                    $day['date'], 'ALL USERS', '', $day['generations'],
                    $this->usd($day['charged']), $this->usd($day['recorded_cost']), $this->usd($day['pixelforge_cost']), $this->usd($day['profit']),
                    $this->reconciled($day['status']),
                ]);

                foreach ($day['users'] as $user) {
                    fputcsv($out, [
                        $day['date'], $this->cell($user['name']), $this->cell($user['email'] ?? ''), $user['generations'],
                        $this->usd($user['charged']), $this->usd($user['provider_cost']), '', $this->usd($user['profit']), '',
                    ]);
                }
            }

            fclose($out);
        }, "profit-report-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv']);
    }

    private function reconciled(mixed $status): string
    {
        return match ($status) {
            'matches' => 'yes',
            'settling' => 'settling',
            'mismatch' => 'NO',
            default => 'unknown',
        };
    }

    private function usd(mixed $money): string
    {
        return $money instanceof Money ? $money->toUsdString() : '';
    }

    /**
     * Neutralise spreadsheet formula injection from user-controlled text (OWASP CSV injection).
     */
    private function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
