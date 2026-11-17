<?php

declare(strict_types=1);

namespace Tests\Feature\Accounts;

use App\Domain\Accounts\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class AccountRolesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_members_are_not_admins_by_default_and_cannot_self_promote(): void
    {
        $user = User::factory()->create();

        $this->assertSame(UserRole::Member, $user->refresh()->role);

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'X', 'email' => $user->email, 'role' => 'admin']);

        $this->assertSame(UserRole::Member, $user->refresh()->role);
    }

    public function test_registration_cannot_choose_a_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'admin',
        ]);

        $this->assertSame(UserRole::Member, User::query()->where('email', 'mallory@example.com')->sole()->role);
    }

    public function test_the_role_command_promotes_and_demotes(): void
    {
        $first = User::factory()->admin()->create(['email' => 'first@example.com']);
        $second = User::factory()->create(['email' => 'second@example.com']);

        $this->artisan('users:role', ['email' => 'second@example.com'])->assertSuccessful();
        $this->assertTrue($second->refresh()->isAdmin());

        $this->artisan('users:role', ['email' => 'first@example.com', 'role' => 'member'])->assertSuccessful();
        $this->assertFalse($first->refresh()->isAdmin());
    }

    public function test_the_last_admin_cannot_be_demoted(): void
    {
        $only = User::factory()->admin()->create(['email' => 'only@example.com']);

        $this->artisan('users:role', ['email' => 'only@example.com', 'role' => 'member'])->assertFailed();

        $this->assertTrue($only->refresh()->isAdmin());
    }

    public function test_role_command_rejects_unknown_users_and_roles(): void
    {
        User::factory()->create(['email' => 'real@example.com']);

        $this->artisan('users:role', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('users:role', ['email' => 'real@example.com', 'role' => 'owner'])->assertFailed();
    }

    public function test_non_admins_are_forbidden_from_every_admin_page(): void
    {
        $member = User::factory()->create();

        foreach (['admin.report', 'admin.report.export', 'admin.operations'] as $name) {
            $this->actingAs($member)->get(route($name))->assertForbidden();
        }

        $this->actingAs($member)->post(route('admin.operations.verify-ledger'))->assertForbidden();
    }

    public function test_guests_are_sent_to_login_from_admin_pages(): void
    {
        $this->get(route('admin.report'))->assertRedirect(route('login'));
    }
}
