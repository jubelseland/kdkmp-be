<?php

use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use Livewire\Volt\Volt;

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertStatus(200);
});

test('register hanya menampilkan role pengelola koperasi', function () {
    $cooperativeRole = Role::findOrCreate('Ketua Register Test', 'web', RoleAudience::Cooperative);
    $platformRole = Role::findOrCreate('pimpinan_register_test', 'web', RoleAudience::Platform);
    $opsRole = Role::findOrCreate('ops_register_test', 'web', RoleAudience::Ops);

    $component = Volt::test('auth.register');

    expect($component->get('roleOptions'))
        ->toHaveKey((string) $cooperativeRole->id)
        ->not->toHaveKey((string) $platformRole->id)
        ->not->toHaveKey((string) $opsRole->id);

    $component
        ->assertSee('Ketua Register Test')
        ->assertDontSee('pimpinan_register_test')
        ->assertDontSee('ops_register_test');
});

test('register menolak role platform sebagai jabatan', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-register-platform-'.uniqid(),
        'name' => 'Koperasi Register Platform Test',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $platformRole = Role::findOrCreate('pembina_register_reject', 'web', RoleAudience::Platform);

    Volt::test('auth.register')
        ->set('name', 'Test User')
        ->set('email', 'reject-platform-role@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('cooperative_id', (string) $cooperative->id)
        ->set('role_id', (string) $platformRole->id)
        ->call('register')
        ->assertHasErrors(['role_id']);

    $this->assertDatabaseMissing('users', [
        'email' => 'reject-platform-role@example.com',
    ]);
});

test('new users can register', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-register-'.uniqid(),
        'name' => 'Koperasi Register Test',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $role = Role::findOrCreate('admin_koperasi_'.uniqid(), 'web', RoleAudience::Cooperative);

    $response = Volt::test('auth.register')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('cooperative_id', (string) $cooperative->id)
        ->set('role_id', (string) $role->id)
        ->call('register');

    $response
        ->assertHasNoErrors()
        ->assertRedirect(route('login', absolute: false));

    $this->assertGuest();

    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'cooperative_id' => $cooperative->id,
        'status' => 'pending',
    ]);

    $user = User::query()->where('email', 'test@example.com')->first();

    $this->assertDatabaseHas(config('permission.table_names.model_has_roles'), [
        'role_id' => $role->id,
        'model_id' => $user->id,
        'model_type' => $user->getMorphClass(),
        'team_id' => $cooperative->id,
    ]);
});
