<?php

declare(strict_types=1);

namespace Tests\Feature\Accounts;

use App\Domain\Accounts\UserRole;
use App\Domain\Billing\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DatabaseSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeding_is_idempotent_and_creates_one_admin_and_one_user(): void
    {
        $this->seedAccounts();
        $this->seedAccounts();

        $this->assertSame(2, User::query()->count());

        $admin = User::query()->where('email', 'admin@darkroom.com')->sole();
        $user = User::query()->where('email', 'user@darkroom.com')->sole();

        $this->assertTrue($admin->isAdmin());
        $this->assertSame(UserRole::Member, $user->role);
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertTrue(Hash::check('password', $user->password));

        $this->assertSame('0.000000000000', $admin->refresh()->balance->toUsdString());
        $this->assertSame('20.000000000000', $user->refresh()->balance->toUsdString());
        $this->assertSame(0, LedgerEntry::query()->whereBelongsTo($admin)->count());
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::TopUp)->count());
    }

    public function test_an_existing_password_and_role_are_never_overwritten(): void
    {
        $this->seedAccounts();

        $admin = User::query()->where('email', 'admin@darkroom.com')->sole();
        $admin->forceFill(['password' => 'Changed-Passw0rd!', 'role' => UserRole::Member])->save();

        $this->seedAccounts();

        $this->assertSame(2, User::query()->count());
        $this->assertSame(UserRole::Member, $admin->refresh()->role);
        $this->assertTrue(Hash::check('Changed-Passw0rd!', $admin->password));
        $this->assertSame(1, LedgerEntry::query()->where('type', LedgerEntryType::TopUp)->count());
    }

    public function test_production_without_a_seed_password_creates_nothing(): void
    {
        $this->fakePasswordBreachCheck();
        app()->detectEnvironment(fn (): string => 'production');
        config(['darkroom.seed_password' => null]);

        $this->seedAccounts();

        $this->assertSame(0, User::query()->count());
    }

    public function test_production_refuses_a_weak_seed_password(): void
    {
        $this->fakePasswordBreachCheck();
        app()->detectEnvironment(fn (): string => 'production');
        config(['darkroom.seed_password' => 'short']);

        $this->seedAccounts();

        $this->assertSame(0, User::query()->count());
    }

    public function test_production_creates_both_accounts_with_a_strong_seed_password(): void
    {
        $this->fakePasswordBreachCheck();
        app()->detectEnvironment(fn (): string => 'production');
        config(['darkroom.seed_password' => 'a-Strong-Passw0rd!']);

        $this->seedAccounts();

        $this->assertSame(2, User::query()->count());
        $this->assertTrue(User::query()->where('email', 'admin@darkroom.com')->sole()->isAdmin());
        $this->assertTrue(Hash::check('a-Strong-Passw0rd!', User::query()->where('email', 'user@darkroom.com')->sole()->password));
    }

    private function seedAccounts(): void
    {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
    }

    private function fakePasswordBreachCheck(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    }
}
