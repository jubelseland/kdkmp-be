<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-auth-residual-'.uniqid(),
        'name' => 'Koperasi Auth Residual',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'email' => 'auth-residual-'.uniqid().'@example.com',
        'password' => Hash::make('PasswordLama123!'),
    ]);
});

it('mengunci envelope GET /api/user sama seperti profile', function () {
    $this->actingAs($this->user)
        ->getJson('/api/user')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Profil berhasil diambil')
        ->assertJsonStructure([
            'data' => [
                'id',
                'name',
                'email',
            ],
        ]);
});

it('mengunci domain code pada update email dan password', function () {
    $this->actingAs($this->user)
        ->putJson('/api/auth/email', [
            'email' => $this->user->email,
            'current_password' => 'PasswordLama123!',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.email_unchanged');

    $this->actingAs($this->user)
        ->putJson('/api/auth/password', [
            'current_password' => 'salah',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.current_password_invalid');

    $this->actingAs($this->user)
        ->putJson('/api/auth/password', [
            'current_password' => 'PasswordLama123!',
            'password' => 'PasswordLama123!',
            'password_confirmation' => 'PasswordLama123!',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.password_unchanged');
});

it('mengunci domain code OTP reset password', function () {
    $this->postJson('/api/auth/verify-otp', [
        'email' => $this->user->email,
        'token' => '123456',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.reset_token_invalid');
});
