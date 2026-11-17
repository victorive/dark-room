<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AdminRoleSeparationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admins_are_sent_to_the_report_instead_of_the_member_pages(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.report'));
        $this->actingAs($admin)->get(route('billing.index'))->assertRedirect(route('admin.report'));
    }

    public function test_admins_cannot_quote_generate_or_buy_credits(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('quotes.store'))->assertForbidden();
        $this->actingAs($admin)->post(route('generations.store'))->assertForbidden();
        $this->actingAs($admin)->post(route('billing.top-ups.store'))->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, Generation::query()->count());
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_members_still_reach_the_studio_and_billing_and_not_the_admin_pages(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('billing.index'))->assertOk();
        $this->actingAs($member)->get(route('admin.report'))->assertForbidden();
    }
}
