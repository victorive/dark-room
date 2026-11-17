<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Models\User;
use Psr\Log\LoggerInterface;

final readonly class AccountRoles
{
    public function __construct(private LoggerInterface $log) {}

    /**
     * @throws AccountFailure when demoting the only admin
     */
    public function assign(User $user, UserRole $role): void
    {
        if ($user->role === $role) {
            return;
        }

        if ($user->role === UserRole::Admin && User::query()->where('role', UserRole::Admin)->count() <= 1) {
            throw AccountFailure::becauseLastAdmin();
        }

        $user->forceFill(['role' => $role])->save();

        $this->log->info('User role changed.', ['user_id' => $user->id, 'role' => $role->value]);
    }
}
