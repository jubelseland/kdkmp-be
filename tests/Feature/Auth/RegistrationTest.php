<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use Livewire\Volt\Volt;

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertStatus(200);
});

test('new users can register', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-register-'.uniqid(),
        'name' => 'Koperasi Register Test',
        'type' => CooperativeType::Umum->value,
        'status' => 'active',
    ]);

    $role = Role::findOrCreate('admin_koperasi_'.uniqid(), 'web');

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
