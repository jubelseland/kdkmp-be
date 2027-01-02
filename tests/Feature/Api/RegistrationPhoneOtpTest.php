<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('auth.phone_verification', true);
    config()->set('services.fonnte.api_token', 'token-uji');
    Http::preventStrayRequests();
    Http::fake(['*fonnte.com/*' => Http::response(['status' => true])]);

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-daftar-'.uniqid(),
        'name' => 'Koperasi Daftar',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->send = fn (string $phone = '081300002222') => $this->postJson('/api/auth/register/send-otp', ['phone' => $phone]);
    $this->verify = fn (?string $otp, string $phone = '081300002222') => $this->postJson('/api/auth/register/verify-otp', ['phone' => $phone, 'token' => $otp]);
    $this->register = fn (array $data = []) => $this->postJson('/api/auth/register', [
        'name' => 'Baru',
        'phone' => '081300002222',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
        ...$data,
    ]);
    $this->otp = function (): ?string {
        preg_match('/\b(\d{6})\b/', Http::recorded()->last()[0]['message'] ?? '', $match);

        return $match[1] ?? null;
    };
    $this->registrationToken = function (): string {
        ($this->send)()->assertSuccessful();

        return ($this->verify)(($this->otp)())->assertSuccessful()->json('data.registration_token');
    };
});

it('membuat akun terverifikasi dan langsung masuk setelah kode benar', function (): void {
    ($this->send)()->assertSuccessful()->assertJsonPath('data.phone', '6281300002222');
    expect(Http::recorded()->last()[0]['target'])->toBe('6281300002222')
        ->and(User::query()->where('phone', '6281300002222')->exists())->toBeFalse();

    $registrationToken = ($this->verify)(($this->otp)())->assertSuccessful()->json('data.registration_token');

    $token = ($this->register)(['registration_token' => $registrationToken])
        ->assertCreated()
        ->assertJsonPath('data.phone_verified', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->json('data.access_token');

    Http::assertSentCount(1);
    $this->withToken($token)->getJson('/api/auth/profile')
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'Baru');
    expect(User::query()->where('phone', '6281300002222')->first()->phone_verified_at)->not->toBeNull();
});

it('menolak daftar tanpa verifikasi nomor', function (): void {
    ($this->register)()->assertUnprocessable()->assertJsonValidationErrors('registration_token');
    ($this->register)(['registration_token' => 'karangan'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.registration_token_invalid');

    expect(User::query()->where('phone', '6281300002222')->exists())->toBeFalse();
});

it('hanya menerima nomor yang diverifikasi, selama 30 menit', function (): void {
    $registrationToken = ($this->registrationToken)();

    ($this->register)(['registration_token' => $registrationToken, 'phone' => '081300009999'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.registration_token_invalid');

    $this->travel(31)->minutes();
    ($this->register)(['registration_token' => $registrationToken])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.registration_token_invalid');
});

it('tidak menghanguskan verifikasi bila isian lain salah', function (): void {
    $registrationToken = ($this->registrationToken)();

    ($this->register)(['registration_token' => $registrationToken, 'name' => ''])->assertUnprocessable();
    ($this->register)(['registration_token' => $registrationToken])->assertCreated();
});

it('mengarahkan nomor yang sudah terdaftar ke login tanpa mengirim kode', function (): void {
    User::factory()->create(['phone' => '6281300002222']);

    ($this->send)()->assertUnprocessable()->assertJsonPath('code', 'auth.phone_registered');
    ($this->send)('123')->assertUnprocessable()->assertJsonValidationErrors('phone');

    Http::assertNothingSent();
});

it('tidak mengirim kode ke nomor milik akun yang sudah dihapus', function (): void {
    User::factory()->create(['phone' => '6281300002222'])->delete();

    ($this->send)()->assertUnprocessable()->assertJsonPath('code', 'auth.phone_registered');
    Http::assertNothingSent();
});

it('membatasi kirim ulang dan kode salah', function (): void {
    ($this->send)()->assertSuccessful();
    ($this->send)()->assertTooManyRequests()->assertJsonPath('code', 'too_many_requests');

    $otp = ($this->otp)();
    foreach (range(1, 5) as $i) {
        ($this->verify)($otp === '000000' ? '111111' : '000000')->assertUnprocessable();
    }
    ($this->verify)($otp)->assertUnprocessable();
});

it('boleh langsung kirim ulang bila WhatsApp gagal', function (): void {
    $this->app->forgetInstance(Factory::class);
    Http::clearResolvedInstances();
    Http::fake(['*fonnte.com/*' => Http::sequence()->push(['status' => false, 'reason' => 'putus'])->push(['status' => true])]);

    ($this->send)()->assertServerError();
    ($this->send)()->assertSuccessful();
});

it('tetap bisa mendaftar tanpa kode bila verifikasi dimatikan', function (): void {
    config()->set('auth.phone_verification', false);

    ($this->register)()->assertCreated()->assertJsonPath('data.phone_verified', false);
});

it('memakai koperasi dari pengaturan server dan mengabaikan pilihan aplikasi', function (): void {
    config(['auth.phone_verification' => false, 'auth.registration_cooperative_id' => (string) $this->cooperative->id]);
    $other = Cooperative::create(['name' => 'Koperasi Lain', 'type' => CooperativeType::Umum, 'status' => 'active']);

    ($this->register)(['cooperative_id' => null])->assertCreated();
    ($this->register)(['cooperative_id' => $other->id, 'phone' => '081300003333'])->assertCreated();

    expect(User::query()->whereIn('phone', ['6281300002222', '6281300003333'])->pluck('cooperative_id')->all())
        ->toBe([$this->cooperative->id, $this->cooperative->id]);
});

it('tetap mewajibkan pilihan koperasi bila server tidak menentukannya', function (): void {
    config(['auth.phone_verification' => false]);

    ($this->register)(['cooperative_id' => null])->assertUnprocessable()->assertJsonValidationErrors('cooperative_id');
});
