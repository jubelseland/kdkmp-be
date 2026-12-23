<?php

use App\Enums\CooperativeType;
use App\Exceptions\PaymentPinException;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\Auth\PhoneVerificationService;
use App\Services\MemberPaymentPinService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-pin-'.uniqid(),
        'name' => 'Koperasi PIN',
        'legal_number' => 'AHU-PIN-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    // Password bawaan factory: "password".
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota PIN',
        'member_number' => 'M-PIN-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);
});

function setPin(string $pin = '482915'): void
{
    test()->actingAs(test()->user)->postJson('/api/v1/member/payment-pin', [
        'pin' => $pin,
        'pin_confirmation' => $pin,
        'password' => 'password',
    ])->assertCreated();
}

it('menampilkan status belum punya PIN', function () {
    $this->actingAs($this->user)->getJson('/api/v1/member/payment-pin')
        ->assertSuccessful()
        ->assertJsonPath('data.has_pin', false)
        ->assertJsonPath('data.is_locked', false)
        ->assertJsonPath('data.remaining_attempts', null);
});

it('mengatur PIN pertama dan menyimpannya sebagai hash', function () {
    setPin('482915');

    $member = $this->member->fresh();

    expect($member->payment_pin)->not->toBe('482915')
        ->and(Hash::check('482915', $member->payment_pin))->toBeTrue()
        ->and($member->payment_pin_set_at)->not->toBeNull()
        ->and($member->toArray())->not->toHaveKey('payment_pin');

    $this->actingAs($this->user)->getJson('/api/v1/member/payment-pin')
        ->assertJsonPath('data.has_pin', true)
        ->assertJsonPath('data.remaining_attempts', 5)
        ->assertJsonMissingPath('data.payment_pin');
});

it('menolak atur PIN dengan password salah, PIN lemah, konfirmasi berbeda, atau yang sudah ada', function () {
    $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin', [
        'pin' => '482915', 'pin_confirmation' => '482915', 'password' => 'salah',
    ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.invalid_password');

    foreach (['111111', '123456', '654321', '121212'] as $weak) {
        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin', [
            'pin' => $weak, 'pin_confirmation' => $weak, 'password' => 'password',
        ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.weak');
    }

    $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin', [
        'pin' => '482915', 'pin_confirmation' => '482916', 'password' => 'password',
    ])->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['pin']]);

    $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin', [
        'pin' => '48291', 'pin_confirmation' => '48291', 'password' => 'password',
    ])->assertUnprocessable()->assertJsonStructure(['errors' => ['pin']]);

    expect($this->member->fresh()->payment_pin)->toBeNull();

    setPin('482915');

    $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin', [
        'pin' => '735018', 'pin_confirmation' => '735018', 'password' => 'password',
    ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.already_set');
});

it('mengubah PIN dengan PIN lama yang benar', function () {
    setPin('482915');

    $this->actingAs($this->user)->putJson('/api/v1/member/payment-pin', [
        'current_pin' => '482915', 'pin' => '735018', 'pin_confirmation' => '735018',
    ])->assertSuccessful()->assertJsonPath('data.has_pin', true);

    expect(Hash::check('735018', $this->member->fresh()->payment_pin))->toBeTrue();

    $this->actingAs($this->user)->putJson('/api/v1/member/payment-pin', [
        'current_pin' => '735018', 'pin' => '735018', 'pin_confirmation' => '735018',
    ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.same_as_current');
});

it('menolak ubah PIN tanpa PIN atau dengan PIN lama salah dan menghitung percobaan', function () {
    $this->actingAs($this->user)->putJson('/api/v1/member/payment-pin', [
        'current_pin' => '482915', 'pin' => '735018', 'pin_confirmation' => '735018',
    ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.not_set');

    setPin('482915');

    $this->actingAs($this->user)->putJson('/api/v1/member/payment-pin', [
        'current_pin' => '000111', 'pin' => '735018', 'pin_confirmation' => '735018',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'payment_pin.invalid')
        ->assertJsonPath('errors.remaining_attempts', 4);

    expect(Hash::check('482915', $this->member->fresh()->payment_pin))->toBeTrue();
});

it('mengunci setelah 5 percobaan salah dan membuka lagi setelah 30 menit', function () {
    setPin('482915');
    $service = app(MemberPaymentPinService::class);

    foreach ([4, 3, 2, 1] as $remaining) {
        try {
            $service->verify($this->member, '000111');
        } catch (PaymentPinException $e) {
            expect($e->errorCode)->toBe('payment_pin.invalid')->and($e->remainingAttempts)->toBe($remaining);
        }
    }

    expect(fn () => $service->verify($this->member, '000111'))
        ->toThrow(PaymentPinException::class, 'terkunci');

    // PIN benar pun ditolak selama terkunci.
    expect(fn () => $service->verify($this->member, '482915'))
        ->toThrow(PaymentPinException::class);

    $this->actingAs($this->user)->getJson('/api/v1/member/payment-pin')
        ->assertJsonPath('data.is_locked', true)
        ->assertJsonPath('data.remaining_attempts', null);

    $this->actingAs($this->user)->putJson('/api/v1/member/payment-pin', [
        'current_pin' => '482915', 'pin' => '735018', 'pin_confirmation' => '735018',
    ])->assertStatus(423)->assertJsonPath('code', 'payment_pin.locked')->assertJsonStructure(['errors' => ['locked_until']]);

    $this->travel(31)->minutes();

    $service->verify($this->member, '482915');

    $member = $this->member->fresh();
    expect($member->payment_pin_failed_attempts)->toBe(0)->and($member->payment_pin_locked_until)->toBeNull();
});

it('percobaan benar mereset hitungan salah', function () {
    setPin('482915');
    $service = app(MemberPaymentPinService::class);

    try {
        $service->verify($this->member, '000111');
    } catch (PaymentPinException) {
    }
    expect($this->member->fresh()->payment_pin_failed_attempts)->toBe(1);

    $service->verify($this->member, '482915');

    expect($this->member->fresh()->payment_pin_failed_attempts)->toBe(0);
});

it('menolak akun tanpa data anggota dan tanpa login', function () {
    $this->getJson('/api/v1/member/payment-pin')->assertUnauthorized();

    $loneUser = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->actingAs($loneUser)->getJson('/api/v1/member/payment-pin')
        ->assertNotFound()
        ->assertJsonPath('code', 'member_not_found');
});

function sentResetCode(): ?string
{
    $request = Http::recorded()->last()[0] ?? null;
    preg_match('/\b(\d{6})\b/', $request['message'] ?? '', $match);

    return $match[1] ?? null;
}

describe('reset PIN lewat OTP WhatsApp', function () {
    beforeEach(function () {
        config()->set('services.fonnte.api_token', 'token-uji');
        Http::preventStrayRequests();
        Http::fake(['*fonnte.com/*' => Http::response(['status' => true])]);

        $this->user->forceFill(['phone' => '6281234567890', 'phone_verified_at' => now()])->save();
    });

    it('mereset PIN yang terkunci dengan kode WhatsApp yang benar', function () {
        setPin('482915');
        $service = app(MemberPaymentPinService::class);

        for ($i = 0; $i < 5; $i++) {
            try {
                $service->verify($this->member, '000111');
            } catch (PaymentPinException) {
            }
        }
        expect($this->member->fresh()->payment_pin_locked_until)->not->toBeNull();

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset/send-otp')->assertSuccessful();
        $code = sentResetCode();
        expect($code)->not->toBeNull();

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $code, 'pin' => '735018', 'pin_confirmation' => '735018',
        ])->assertSuccessful()->assertJsonPath('data.is_locked', false);

        $member = $this->member->fresh();
        expect(Hash::check('735018', $member->payment_pin))->toBeTrue()
            ->and($member->payment_pin_locked_until)->toBeNull()
            ->and($member->payment_pin_failed_attempts)->toBe(0);

        // Kode hanya sekali pakai.
        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $code, 'pin' => '246802', 'pin_confirmation' => '246802',
        ])->assertUnprocessable()->assertJsonPath('code', 'auth.reset_token_expired');
    });

    it('menolak kode salah dan tidak mengubah PIN', function () {
        setPin('482915');

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset/send-otp')->assertSuccessful();
        $code = sentResetCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $wrong, 'pin' => '735018', 'pin_confirmation' => '735018',
        ])->assertUnprocessable()->assertJsonPath('code', 'auth.otp_invalid');

        expect(Hash::check('482915', $this->member->fresh()->payment_pin))->toBeTrue();
    });

    it('tidak menghabiskan kode bila PIN baru lemah', function () {
        setPin('482915');

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset/send-otp')->assertSuccessful();
        $code = sentResetCode();

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $code, 'pin' => '111111', 'pin_confirmation' => '111111',
        ])->assertUnprocessable()->assertJsonPath('code', 'payment_pin.weak');

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $code, 'pin' => '735018', 'pin_confirmation' => '735018',
        ])->assertSuccessful();
    });

    it('menolak kode OTP milik keperluan lain dan akun tanpa nomor terverifikasi', function () {
        setPin('482915');

        // Kode verifikasi nomor tidak bisa dipakai mereset PIN.
        $this->user->forceFill(['phone_verified_at' => null])->save();
        app(PhoneVerificationService::class)->send($this->user);
        $phoneCode = sentResetCode();
        $this->user->forceFill(['phone_verified_at' => now()])->save();

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset', [
            'code' => $phoneCode, 'pin' => '735018', 'pin_confirmation' => '735018',
        ])->assertUnprocessable()->assertJsonPath('code', 'auth.reset_token_expired');

        $this->user->forceFill(['phone_verified_at' => null])->save();

        $this->actingAs($this->user)->postJson('/api/v1/member/payment-pin/reset/send-otp')->assertUnprocessable();
    });
});

describe('aksi admin PIN anggota', function () {
    beforeEach(function () {
        Gate::before(fn (): bool => true);
        $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->cooperative, isQuiet: true);
    });

    it('membuka kunci tanpa mengganti PIN', function () {
        $this->member->forceFill([
            'payment_pin' => Hash::make('482915'),
            'payment_pin_failed_attempts' => 0,
            'payment_pin_locked_until' => now()->addMinutes(20),
        ])->save();

        Livewire::test(ViewMember::class, ['record' => $this->member->getKey()])
            ->assertActionVisible('unlock_payment_pin')
            ->callAction('unlock_payment_pin')
            ->assertNotified();

        $member = $this->member->fresh();
        expect($member->payment_pin_locked_until)->toBeNull()
            ->and(Hash::check('482915', $member->payment_pin))->toBeTrue();
    });

    it('menghapus PIN agar anggota mengatur ulang', function () {
        setPin('482915');

        Livewire::test(ViewMember::class, ['record' => $this->member->getKey()])
            ->assertActionVisible('reset_payment_pin')
            ->assertActionHidden('unlock_payment_pin')
            ->callAction('reset_payment_pin')
            ->assertNotified();

        expect($this->member->fresh()->payment_pin)->toBeNull();

        $this->actingAs($this->user)->getJson('/api/v1/member/payment-pin')->assertJsonPath('data.has_pin', false);
    });

    it('menyembunyikan aksi reset bila anggota belum punya PIN', function () {
        Livewire::test(ViewMember::class, ['record' => $this->member->getKey()])
            ->assertActionHidden('reset_payment_pin');
    });
});
