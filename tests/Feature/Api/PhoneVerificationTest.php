<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('auth.phone_verification', true);
    config()->set('services.fonnte.api_token', 'token-uji');
    Http::preventStrayRequests();
    Http::fake(['*fonnte.com/*' => Http::response(['status' => true])]);

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-verif-'.uniqid(),
        'name' => 'Koperasi Verifikasi',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'phone' => '6281234567890',
        'password' => Hash::make('PasswordLama123!'),
    ]);
});

function sentOtp(): ?string
{
    $request = Http::recorded()->last()[0] ?? null;
    preg_match('/\b(\d{6})\b/', $request['message'] ?? '', $match);

    return $match[1] ?? null;
}

it('mengirim kode saat mendaftar', function (): void {
    $this->postJson('/api/auth/register', [
        'name' => 'Baru',
        'phone' => '081300002222',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
    ])->assertCreated()->assertJsonPath('data.phone_verified', false);

    expect(sentOtp())->not->toBeNull();
});

it('meminta verifikasi untuk keanggotaan, keuangan, dan kurir', function (string $method, string $path): void {
    $this->actingAs($this->user)
        ->json($method, $path)
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.phone_unverified');
})->with([
    'ajukan keanggotaan' => ['POST', '/api/auth/verify-member'],
    'ubah profil anggota' => ['PUT', '/api/auth/profile'],
    'simpanan' => ['GET', '/api/savings/accounts'],
    'pinjaman v1' => ['GET', '/api/v1/loans'],
    'rekening bank' => ['GET', '/api/member-bank-accounts'],
    'pengunduran diri' => ['GET', '/api/resignations'],
    'program tabungan' => ['GET', '/api/program-accounts'],
    'kurir' => ['GET', '/api/courier/profile'],
]);

it('membiarkan belanja dan melihat profil tanpa verifikasi', function (string $path): void {
    $this->actingAs($this->user)->getJson($path)->assertSuccessful();
})->with([
    'profil' => '/api/auth/profile',
    'status keanggotaan' => '/api/v1/auth/member-verification-status',
    'produk' => '/api/products',
    'keranjang' => '/api/v1/cart',
    'pesanan' => '/api/orders',
    'alamat' => '/api/member-addresses',
    'metode bayar' => '/api/payment-methods',
]);

it('langsung memberi token setelah mendaftar', function (): void {
    $token = $this->postJson('/api/auth/register', [
        'name' => 'Langsung',
        'phone' => '081300003333',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
    ])->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.name', 'Langsung')
        ->json('data.access_token');

    $this->withToken($token)->getJson('/api/auth/profile')
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'Langsung');
});

it('membuka API setelah kode yang benar', function (): void {
    $this->actingAs($this->user)->postJson('/api/auth/phone/send-otp')->assertSuccessful();
    $this->actingAs($this->user)->postJson('/api/auth/phone/verify', ['token' => sentOtp()])
        ->assertSuccessful()
        ->assertJsonPath('data.phone_verified', true);

    $this->actingAs($this->user->fresh())->getJson('/api/member-bank-accounts')->assertJsonMissing(['code' => 'auth.phone_unverified']);
});

it('menahan kirim ulang selama 60 detik', function (): void {
    $this->actingAs($this->user)->postJson('/api/auth/phone/send-otp')->assertSuccessful();
    $this->actingAs($this->user)->postJson('/api/auth/phone/send-otp')->assertTooManyRequests();

    $this->travel(61)->seconds();
    $this->actingAs($this->user)->postJson('/api/auth/phone/send-otp')->assertSuccessful();
});

it('menghanguskan kode setelah lima kali salah atau 10 menit', function (string $case): void {
    $this->actingAs($this->user)->postJson('/api/auth/phone/send-otp')->assertSuccessful();
    $otp = sentOtp();

    if ($case === 'salah') {
        foreach (range(1, 5) as $i) {
            $this->actingAs($this->user)
                ->postJson('/api/auth/phone/verify', ['token' => $otp === '000000' ? '111111' : '000000'])
                ->assertUnprocessable();
        }
    } else {
        $this->travel(11)->minutes();
    }

    $this->actingAs($this->user)->postJson('/api/auth/phone/verify', ['token' => $otp])->assertUnprocessable();
})->with(['salah', 'kedaluwarsa']);

it('meminta verifikasi ulang setelah nomor diganti', function (): void {
    $this->user->forceFill(['phone_verified_at' => now()])->save();

    $this->actingAs($this->user)
        ->putJson('/api/auth/phone', ['phone' => '081399998888', 'current_password' => 'PasswordLama123!'])
        ->assertSuccessful()
        ->assertJsonPath('data.phone_verified', false);

    expect(Http::recorded()->last()[0]['target'])->toBe('6281399998888');
});

it('menganggap nomor terverifikasi setelah reset password lewat WhatsApp', function (): void {
    $this->postJson('/api/auth/forgot-password', ['login' => '081234567890'])->assertSuccessful();

    $this->postJson('/api/auth/reset-password', [
        'login' => '081234567890',
        'token' => sentOtp(),
        'password' => 'PasswordBaru456!',
        'password_confirmation' => 'PasswordBaru456!',
    ])->assertSuccessful();

    expect($this->user->fresh()->phone_verified_at)->not->toBeNull();
});
