<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

final class AdminReportTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(12, 0));

        $this->admin = User::factory()->admin()->create(['name' => 'Ada']);

        $bob = User::factory()->create(['name' => 'Bob']);

        $this->succeeded($this->admin, '2026-11-16 09:00:00', 62_780_000_000);
        $this->succeeded($bob, '2026-11-16 23:59:59', 100_000_000_000);
        $this->succeeded($bob, '2026-11-17 00:00:01', 40_000_000_000, createdAt: '2026-11-16 23:59:00');
        Generation::factory()->for($bob)->submitted(GenerationStatus::Failed)->create(['completed_at' => '2026-11-16 10:00:00']);
        Generation::factory()->for($bob)->submitted(GenerationStatus::Processing)->create();
    }

    public function test_daily_totals_match_pixelforge_usage_and_profit_is_charged_minus_cost(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [1, '0.040000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/Report')
                ->where('providerAvailable', true)
                ->where('days.0.date', '2026-11-17')
                ->where('days.0.generations', 1)
                ->where('days.0.status', 'matches')
                ->where('days.1.date', '2026-11-16')
                ->where('days.1.generations', 2)
                ->where('days.1.charged.exact', '$0.203475000000')
                ->where('days.1.pixelforge_cost.exact', '$0.162780000000')
                ->where('days.1.profit.exact', '$0.040695000000')
                ->where('days.1.status', 'matches')
                ->has('days.1.users', 2)
                ->where('days.1.users.0.name', 'Ada')
                ->where('totals.charged.exact', '$0.253475000000')
                ->where('totals.profit.exact', '$0.050695000000'));
    }

    public function test_per_user_totals_and_margin_over_the_range(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [1, '0.040000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('users.0.name', 'Bob')
                ->where('users.0.generations', 2)
                ->where('users.0.charged.exact', '$0.175000000000')
                ->where('users.1.name', 'Ada')
                ->where('totals.margin', '20.0%'));
    }

    public function test_csv_export_has_exact_amounts_and_neutralises_formula_injection(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [1, '0.040000000']]);
        User::query()->where('name', 'Bob')->update(['name' => '=HYPERLINK("http://evil")']);

        $csv = $this->actingAs($this->admin)
            ->get(route('admin.report.export', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
            ->streamedContent();

        $rows = array_map('str_getcsv', array_filter(explode("\n", $csv)));
        $this->assertSame(['date', 'user_name', 'user_email', 'generations', 'charged_usd', 'provider_cost_usd', 'pixelforge_reported_cost_usd', 'profit_usd', 'reconciled'], $rows[0]);
        $this->assertContains(['2026-11-16', 'ALL USERS', '', '2', '0.203475000000', '0.162780000000', '0.162780000000', '0.040695000000', 'yes'], $rows);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_a_past_day_that_disagrees_with_pixelforge_is_a_mismatch(): void
    {
        $this->fakeUsage(['2026-11-16' => [3, '0.200000000'], '2026-11-17' => [1, '0.040000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('days.1.status', 'mismatch')
                ->where('days.1.difference.exact', '-$0.037220000000')
                ->where('days.1.profit.exact', '$0.040695000000'));
    }

    public function test_images_still_finishing_today_show_as_settling_and_never_as_a_loss(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [2, '0.080000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('days.0.status', 'settling')
                ->where('days.0.missing', 1)
                ->where('days.0.profit.exact', '$0.010000000000')
                ->where('totals.profit.exact', '$0.050695000000'));
    }

    public function test_a_gap_larger_than_what_is_in_flight_stays_a_mismatch_even_today(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [3, '0.120000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('days.0.status', 'mismatch'));
    }

    public function test_a_gap_where_our_cost_is_higher_than_pixelforges_is_never_settling(): void
    {
        $this->fakeUsage(['2026-11-16' => [2, '0.162780000'], '2026-11-17' => [2, '0.030000000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('days.0.status', 'mismatch'));
    }

    public function test_report_still_renders_from_our_records_when_pixelforge_is_down(): void
    {
        Http::fake([self::PF_BASE.'/usage*' => Http::response('down', 503)]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-11-16', 'to' => '2026-11-16']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('providerAvailable', false)
                ->where('days.0.status', null)
                ->where('days.0.profit.exact', '$0.040695000000'));
    }

    public function test_range_is_capped_at_pixelforges_92_day_limit(): void
    {
        $this->fakeUsage([]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['from' => '2026-01-01', 'to' => '2026-11-17']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('from', '2026-08-18')->has('days', 92));
    }

    private function succeeded(User $user, string $completedAt, int $costPicos, ?string $createdAt = null): void
    {
        Generation::factory()->for($user)->submitted(GenerationStatus::Succeeded)->create([
            'provider_cost_picos' => $costPicos,
            'charge_picos' => intdiv($costPicos * 5, 4),
            'completed_at' => $completedAt,
            'created_at' => $createdAt ?? $completedAt,
        ]);
    }

    /**
     * @param  array<string, array{int, string}>  $days  date => [generations, cost_usd]
     */
    private function fakeUsage(array $days): void
    {
        Http::fake([self::PF_BASE.'/usage*' => Http::response([
            'object' => 'usage',
            'data' => array_map(fn (string $date, array $day): array => [
                'date' => $date,
                'generations' => $day[0],
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => $day[1],
            ], array_keys($days), $days),
        ])]);
    }
}
