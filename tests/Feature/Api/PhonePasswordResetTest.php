<?php

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    config()->set('services.fonnte.api_token', 'token-uji');
    Http::preventStrayRequests();
    Http::fake(['*fonnte.com/*' => Http::response(['status' => true])]);
    Mail::fake();

    $this->user = User::factory()->create(['email' => null, 'phone' => '6281234567890']);
});

it('mengirim OTP lewat WhatsApp lalu mereset password', function (): void {
    $this->postJson('/api/auth/forgot-password', ['login' => '081234567890'])
        ->assertSuccessful()
        ->assertJsonPath('data.phone', '6281234567890');

    Mail::assertNothingSent();

    $otp = null;
    Http::assertSent(function ($request) use (&$otp): bool {
        preg_match('/\b(\d{6})\b/', $request['message'], $match);
        $otp = $match[1] ?? null;

        return $request['target'] === '6281234567890' && $otp !== null;
    });

    $this->postJson('/api/auth/verify-otp', ['login' => '+6281234567890', 'token' => $otp])->assertSuccessful();

    $this->postJson('/api/auth/reset-password', [
        'login' => '081234567890',
        'token' => $otp,
        'password' => 'PasswordBaru456!',
        'password_confirmation' => 'PasswordBaru456!',
    ])->assertSuccessful();

    expect(Hash::check('PasswordBaru456!', $this->user->fresh()->password))->toBeTrue();
});

it('menjawab sama untuk akun yang tidak terdaftar tanpa mengirim apa pun', function (array $payload, string $message): void {
    $this->postJson('/api/auth/forgot-password', $payload)
        ->assertSuccessful()
        ->assertJsonPath('message', $message);

    Http::assertNothingSent();
    Mail::assertNotSent(PasswordResetMail::class);
})->with([
    'email' => [['email' => 'tidak-ada@example.com'], 'Kode OTP telah dikirim ke email Anda. Kode berlaku selama 60 menit.'],
    'HP' => [['login' => '081999999999'], 'Kode OTP telah dikirim ke WhatsApp Anda. Kode berlaku selama 60 menit.'],
]);

it('menghanguskan OTP setelah lima kali salah', function (): void {
    DB::table('password_reset_tokens')->insert([
        'email' => '6281234567890',
        'token' => Hash::make('123456'),
        'created_at' => now(),
    ]);

    foreach (range(1, 5) as $i) {
        $this->travel(2)->minutes();
        $this->postJson('/api/auth/verify-otp', ['login' => '081234567890', 'token' => '000000'])
            ->assertUnprocessable();
    }

    expect(DB::table('password_reset_tokens')->where('email', '6281234567890')->exists())->toBeFalse();
});
