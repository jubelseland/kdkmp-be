<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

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

    $role = Role::withoutGlobalScopes()->create([
        'name' => 'admin_koperasi_'.uniqid(),
        'guard_name' => 'web',
        'team_id' => null,
    ]);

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
});
