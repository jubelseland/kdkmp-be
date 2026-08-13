<?php

namespace App\Data;

use App\Models\Member;

readonly class MemberStoreResult
{
    public function __construct(
        public Member $member,
        public bool $restored,
    ) {}
}
