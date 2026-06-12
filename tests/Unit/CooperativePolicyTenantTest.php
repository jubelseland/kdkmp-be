<?php

use App\Models\Cooperative;
use App\Policies\CooperativePolicy;
use Illuminate\Foundation\Auth\User as AuthUser;
use Tests\TestCase;

uses(TestCase::class);

it('membatasi view ke koperasi sendiri bila bukan super admin', function () {
    $policy = new CooperativePolicy;

    $user = new class extends AuthUser
    {
        public int $cooperative_id = 10;

        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'View:Cooperative';
        }

        public function isSuperAdmin(): bool
        {
            return false;
        }

        public function hasRole($roles, $guard = null): bool
        {
            return false;
        }
    };

    $own = Cooperative::make()->forceFill(['id' => 10]);
    $other = Cooperative::make()->forceFill(['id' => 99]);

    expect($policy->view($user, $own))->toBeTrue()
        ->and($policy->view($user, $other))->toBeFalse();
});

it('super admin platform bisa view semua koperasi', function () {
    $policy = new CooperativePolicy;

    $user = new class extends AuthUser
    {
        public ?int $cooperative_id = null;

        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'View:Cooperative';
        }

        public function isSuperAdmin(): bool
        {
            return true;
        }
    };

    $cooperative = Cooperative::make()->forceFill(['id' => 999]);

    expect($policy->view($user, $cooperative))->toBeTrue();
});
