<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

final class AdminOperationsTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        $this->fakePixelforge();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_can_see_operations_or_run_verification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.operations'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.operations.verify-ledger'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.report.export'))->assertForbidden();
    }

    public function test_snapshot_shows_stuck_generations_duplicates_and_the_reconciler_heartbeat(): void
    {
        $user = $this->fundedUser();
        $generation = $this->submit($user);
        Generation::factory()->for($user)->submitted(GenerationStatus::Processing)->create(['created_at' => now()->subMinutes(30)]);

        $event = $this->event('generation.processing', $this->snapshotOf($generation, 'processing'));
        $this->deliver($event)->assertOk();
        $this->deliver($event)->assertOk();
        $this->deliver($event)->assertOk();
        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->actingAs($this->admin)->get(route('admin.operations'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/Operations')
                ->has('snapshot.in_flight', 2)
                ->where('snapshot.stuck_count', 1)
                ->where('snapshot.webhooks_24h.events', 1)
                ->where('snapshot.webhooks_24h.rejected', 0)
                ->where('snapshot.webhooks_24h.duplicate_deliveries', 2)
                ->where('snapshot.recent_events.0.deliveries', 3)
                ->where('snapshot.reconciler.stale', false));
    }

    public function test_verify_now_reports_a_consistent_ledger(): void
    {
        $this->fundedUser();

        $this->actingAs($this->admin)
            ->post(route('admin.operations.verify-ledger'))
            ->assertRedirect(route('admin.operations'))
            ->assertInertiaFlash('toast.type', 'success');
    }

    public function test_verify_now_surfaces_breaches(): void
    {
        $user = $this->fundedUser();
        DB::table('users')->where('id', $user->id)->increment('balance_picos');

        $this->actingAs($this->admin)
            ->post(route('admin.operations.verify-ledger'))
            ->assertInertiaFlash('toast.type', 'error');

        $this->actingAs($this->admin)->get(route('admin.operations'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('snapshot.ledger.breaches', 1));
    }
}
