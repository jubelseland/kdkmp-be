<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->user = User::factory()->create(['password' => Hash::make('PasswordLama123!')]);
    $this->current = $this->user->createToken('hp-ini')->plainTextToken;
    $this->other = $this->user->createToken('hp-lain')->plainTextToken;
});

it('mewajibkan password saat mengganti email', function (): void {
    $this->withToken($this->current)
        ->putJson('/api/auth/email', ['email' => 'baru@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $this->withToken($this->current)
        ->putJson('/api/auth/email', ['email' => 'baru@example.com', 'current_password' => 'salah'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.current_password_invalid');

    expect($this->user->fresh()->email)->not->toBe('baru@example.com');

    $this->withToken($this->current)
        ->putJson('/api/auth/email', ['email' => 'baru@example.com', 'current_password' => 'PasswordLama123!'])
        ->assertSuccessful();

    expect($this->user->fresh()->email)->toBe('baru@example.com');
});

it('mengeluarkan perangkat lain saat password diganti', function (): void {
    $this->withToken($this->current)
        ->putJson('/api/auth/password', [
            'current_password' => 'PasswordLama123!',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])
        ->assertSuccessful();

    expect($this->user->tokens()->pluck('name')->all())->toBe(['hp-ini']);
});

it('mencabut semua token saat password direset oleh pihak lain', function (): void {
    $this->user->update(['password' => Hash::make('DariAdmin123!')]);

    expect($this->user->tokens()->count())->toBe(0);
});

it('mengakhiri token setelah 30 hari', function (): void {
    $this->withToken($this->current)->getJson('/api/auth/profile')->assertSuccessful();

    $this->travel(31)->days();
    $this->app['auth']->forgetGuards();

    $this->withToken($this->current)->getJson('/api/auth/profile')->assertUnauthorized();
});
