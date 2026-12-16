<?php

use App\Enums\CooperativeType;
use App\Mail\PasswordResetMail;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-auth-session-'.uniqid(),
        'name' => 'Koperasi Auth Session',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'email' => 'auth-session-'.uniqid().'@example.com',
        'password' => Hash::make('PasswordRahasia123!'),
    ]);
});

it('mengunci envelope login sukses beserta token bearer', function () {
    $this->postJson('/api/auth/login', [
        'email' => $this->user->email,
        'password' => 'PasswordRahasia123!',
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Login berhasil')
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.user.email', $this->user->email)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure([
            'data' => [
                'user' => ['id', 'name', 'email', 'cooperative', 'roles'],
                'access_token',
                'token_type',
            ],
        ]);
});

it('mengembalikan code auth.invalid_credentials saat kredensial salah', function () {
    $this->postJson('/api/auth/login', [
        'email' => $this->user->email,
        'password' => 'password-salah',
    ])
        ->assertUnauthorized()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Email atau password salah')
        ->assertJsonPath('code', 'auth.invalid_credentials');
});

it('logout mencabut token akses saat ini', function () {
    $token = $this->user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/auth/logout')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Logout berhasil');

    expect($this->user->tokens()->count())->toBe(0);
});

it('registrasi sukses mengembalikan 201 dengan resource user', function () {
    $email = 'register-'.uniqid().'@example.com';

    config()->set('auth.phone_verification', false);

    $this->postJson('/api/auth/register', [
        'name' => 'Anggota Baru',
        'email' => $email,
        'phone' => '0812'.random_int(10000000, 99999999),
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
    ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Pendaftaran berhasil')
        ->assertJsonPath('data.email', $email)
        ->assertJsonPath('data.cooperative.id', $this->cooperative->id)
        ->assertJsonStructure([
            'data' => ['id', 'name', 'email', 'cooperative', 'roles'],
        ]);
});

it('forgot password mengirim OTP dan menyimpan token reset', function () {
    Mail::fake();

    $this->postJson('/api/auth/forgot-password', [
        'email' => $this->user->email,
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Kode OTP telah dikirim ke email Anda. Kode berlaku selama 60 menit.')
        ->assertJsonPath('data.email', $this->user->email);

    Mail::assertSent(PasswordResetMail::class);

    expect(
        DB::table('password_reset_tokens')->where('email', $this->user->email)->exists()
    )->toBeTrue();
});

it('reset password memakai OTP valid dan token hanya bisa dipakai sekali', function () {
    DB::table('password_reset_tokens')->insert([
        'email' => $this->user->email,
        'token' => Hash::make('123456'),
        'created_at' => now(),
    ]);

    $this->postJson('/api/auth/verify-otp', [
        'email' => $this->user->email,
        'token' => '123456',
    ])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Kode OTP valid');

    $this->postJson('/api/auth/reset-password', [
        'email' => $this->user->email,
        'token' => '123456',
        'password' => 'PasswordBaru456!',
        'password_confirmation' => 'PasswordBaru456!',
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Password berhasil direset. Silakan login dengan password baru Anda.');

    expect(Hash::check('PasswordBaru456!', $this->user->fresh()->password))->toBeTrue()
        ->and($this->user->tokens()->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', $this->user->email)->exists())->toBeFalse();

    // Token sudah terhapus: pemakaian kedua harus ditolak
    $this->postJson('/api/auth/reset-password', [
        'email' => $this->user->email,
        'token' => '123456',
        'password' => 'PasswordLain789!',
        'password_confirmation' => 'PasswordLain789!',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.reset_token_invalid');
});

it('menolak OTP kadaluarsa dengan code auth.reset_token_expired', function () {
    DB::table('password_reset_tokens')->insert([
        'email' => $this->user->email,
        'token' => Hash::make('123456'),
        'created_at' => now()->subMinutes(61),
    ]);

    $this->postJson('/api/auth/verify-otp', [
        'email' => $this->user->email,
        'token' => '123456',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.reset_token_expired');

    expect(
        DB::table('password_reset_tokens')->where('email', $this->user->email)->exists()
    )->toBeFalse();
});
