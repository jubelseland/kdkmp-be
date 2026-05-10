<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\SafePermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('tidak melempar exception bila nama permission belum ada di database', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Uji SafePermission',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    $result = SafePermission::userCanAny($user, [
        'fake:PermissionMissingDuringTest',
        'view_any:_nonexistent_xyz123',
    ]);

    expect($result)->toBeFalse();
});
