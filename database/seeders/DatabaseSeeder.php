<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Accounts\UserRole;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Runs on every container start, so it must be idempotent and must never overwrite an
 * existing password or role: an operator's changes survive restarts.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Credits use fixed idempotency keys, so a restart can never credit twice.
     *
     * @var list<array{name: string, email: string, role: UserRole, credit: ?string}>
     */
    private const array ACCOUNTS = [
        ['name' => 'Admin', 'email' => 'admin@darkroom.com', 'role' => UserRole::Admin, 'credit' => null],
        ['name' => 'User', 'email' => 'user@darkroom.com', 'role' => UserRole::Member, 'credit' => 'seed:user-credit'],
    ];

    public function run(Ledger $ledger): void
    {
        $password = $this->password();

        if ($password === null) {
            return;
        }

        foreach (self::ACCOUNTS as $account) {
            // firstOrCreate also catches a unique violation if two instances start together.
            $user = User::query()->firstOrCreate(
                ['email' => $account['email']],
                ['name' => $account['name'], 'password' => $password],
            );

            if ($user->wasRecentlyCreated) {
                $user->forceFill(['role' => $account['role']])->save();
            }

            if ($account['credit'] !== null) {
                $ledger->topUp($user, Money::ofCents(2000), $account['credit']);
            }
        }
    }

    /**
     * Outside production the demo password is fixed and documented. In production it must
     * come from SEED_PASSWORD and satisfy the same rules as a registered password; without
     * it nothing is created, so a deployment never has a known default credential.
     */
    private function password(): ?string
    {
        $password = config('darkroom.seed_password');
        $password = is_string($password) && $password !== '' ? $password : null;

        if (! app()->isProduction()) {
            return $password ?? 'password';
        }

        if ($password === null) {
            $this->warn('SEED_PASSWORD is not set; no demo accounts were created.');

            return null;
        }

        $validator = Validator::make(['password' => $password], ['password' => Password::defaults()]);

        if ($validator->fails()) {
            $this->warn('SEED_PASSWORD does not satisfy the production password rules; no demo accounts were created.');

            return null;
        }

        return $password;
    }

    private function warn(string $message): void
    {
        Log::warning($message);
        $this->command?->warn($message);
    }
}
