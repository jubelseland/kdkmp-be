<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Http\Client\Factory;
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

describe('ganti nomor', function (): void {
    beforeEach(function (): void {
        $this->user->forceFill(['phone_verified_at' => now()->subDay()])->save();
        $this->change = fn (string $phone = '081399998888') => $this->actingAs($this->user)
            ->putJson('/api/auth/phone', ['phone' => $phone, 'current_password' => 'PasswordLama123!']);
        $this->confirm = fn (?string $otp) => $this->actingAs($this->user)->postJson('/api/auth/phone/verify', ['token' => $otp]);
    });

    it('baru menyimpan nomor setelah kodenya benar', function (): void {
        ($this->change)()
            ->assertSuccessful()
            ->assertJsonPath('data.phone', '6281234567890')
            ->assertJsonPath('data.phone_verified', true)
            ->assertJsonPath('data.pending_phone', '6281399998888');

        expect(Http::recorded()->last()[0]['target'])->toBe('6281399998888')
            ->and($this->user->fresh()->phone)->toBe('6281234567890');

        $otp = sentOtp();
        ($this->confirm)($otp === '000000' ? '111111' : '000000')->assertUnprocessable();
        expect($this->user->fresh()->phone)->toBe('6281234567890');

        ($this->confirm)($otp)
            ->assertSuccessful()
            ->assertJsonPath('data.phone', '6281399998888')
            ->assertJsonPath('data.phone_verified', true);
        expect($this->user->fresh()->phone)->toBe('6281399998888');
    });

    it('menolak nomor yang keburu dipakai akun lain', function (): void {
        ($this->change)()->assertSuccessful();
        $otp = sentOtp();
        User::factory()->create(['phone' => '6281399998888']);

        ($this->confirm)($otp)->assertUnprocessable()->assertJsonPath('code', 'auth.phone_registered');
        expect($this->user->fresh()->phone)->toBe('6281234567890');
    });

    it('membatalkan kode bila nomor akun sudah berubah lewat jalur lain', function (): void {
        ($this->change)()->assertSuccessful();
        $otp = sentOtp();
        $this->user->update(['phone' => '6281377776666']);

        ($this->confirm)($otp)->assertUnprocessable();
        expect($this->user->fresh()->phone)->toBe('6281377776666');
    });

    it('menolak nomor yang sama dan yang sudah terverifikasi', function (): void {
        ($this->change)('081234567890')->assertUnprocessable()->assertJsonPath('code', 'auth.phone_already_verified');
        Http::assertNothingSent();
    });

    it('tidak mengubah nomor bila WhatsApp gagal', function (): void {
        Http::clearResolvedInstances();
        $this->app->forgetInstance(Factory::class);
        Http::fake(['*fonnte.com/*' => Http::response(['status' => false, 'reason' => 'putus'])]);

        ($this->change)()->assertServerError();
        expect($this->user->fresh()->phone)->toBe('6281234567890');
    });

    it('mengisi nomor pertama kali untuk akun tanpa nomor', function (): void {
        $this->user->forceFill(['phone' => null, 'phone_verified_at' => null])->save();

        ($this->change)()->assertSuccessful()->assertJsonPath('data.phone', null);
        ($this->confirm)(sentOtp())->assertSuccessful()->assertJsonPath('data.phone', '6281399998888');
    });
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
