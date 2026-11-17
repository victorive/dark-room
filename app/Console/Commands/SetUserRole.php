<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Accounts\AccountFailure;
use App\Domain\Accounts\AccountRoles;
use App\Domain\Accounts\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('users:role {email : The user to change} {role=admin : member or admin}')]
#[Description('Promote or demote a user')]
final class SetUserRole extends Command
{
    public function handle(AccountRoles $roles): int
    {
        $role = UserRole::tryFrom((string) $this->argument('role'));
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($role === null || $user === null) {
            $this->error($role === null ? 'Role must be "member" or "admin".' : 'No user with that email.');

            return self::FAILURE;
        }

        try {
            $roles->assign($user, $role);
        } catch (AccountFailure $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$user->email} is now {$role->value}.");

        return self::SUCCESS;
    }
}
