<?php

namespace App\Services;

use App\Models\User;

final readonly class UserStatusChange
{
    public function __construct(
        public User $user,
        public bool $emailSent = false,
        public bool $emailFailed = false,
    ) {}
}
