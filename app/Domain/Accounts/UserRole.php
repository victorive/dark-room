<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

enum UserRole: string
{
    case Member = 'member';
    case Admin = 'admin';
}
