<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-paymethod-'.uniqid(),
        'name' => 'Koperasi Pay Method',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer BRI',
        'type' => 'bank_transfer',
        'payment_mode' => PaymentMode::Manual,
        'description' => 'Transfer manual',
        'is_active' => true,
        'requires_proof' => true,
        'allowed_transaction_types' => ['savings', 'orders'],
    ]);

    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Nonaktif',
        'type' => 'cash',
        'is_active' => false,
        'requires_proof' => false,
    ]);
});

it('mengunci kontrak daftar dan detail metode pembayaran', function () {
    $this->actingAs($this->user)
        ->getJson('/api/payment-methods')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.payment_methods.0.name', 'Transfer BRI')
        ->assertJsonPath('data.payment_methods.0.payment_mode', 'manual')
        ->assertJsonStructure([
            'data' => [
                'payment_methods' => [[
                    'id',
                    'name',
                    'type',
                    'payment_mode',
                    'description',
                    'account_details',
                    'requires_proof',
                    'icon',
                    'allowed_transaction_types',
                ]],
                'total',
            ],
        ]);

    $this->actingAs($this->user)
        ->getJson('/api/payment-methods/'.$this->paymentMethod->id)
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'Transfer BRI')
        ->assertJsonPath('data.requires_proof', true);
});

it('mengunci code payment_method.not_found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/payment-methods/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'payment_method.not_found');
});
