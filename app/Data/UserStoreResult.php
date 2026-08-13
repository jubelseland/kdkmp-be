<?php

namespace App\Data;

use App\Models\User;

readonly class UserStoreResult
{
    public function __construct(
        public User $user,
        public bool $restored,
    ) {}
}
