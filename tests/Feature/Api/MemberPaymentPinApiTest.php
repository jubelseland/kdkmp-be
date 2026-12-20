<?php

use App\Enums\CooperativeType;
use App\Exceptions\PaymentPinException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberPaymentPinService;
use Illuminate\Support\Facades\Hash;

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
