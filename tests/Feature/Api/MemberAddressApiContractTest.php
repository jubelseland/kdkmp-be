<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->province = Province::create([
        'code' => '36',
        'name' => 'Banten',
    ]);
    $this->regency = Regency::create([
        'code' => '3601',
        'name' => 'Tangerang',
        'province_id' => $this->province->id,
    ]);
    $this->district = District::create([
        'code' => '360101',
        'name' => 'Kosambi',
        'regency_id' => $this->regency->id,
    ]);
    $this->village = Village::create([
        'code' => '36010101',
        'name' => 'Salembaran',
        'district_id' => $this->district->id,
    ]);

    $this->cooperative = Cooperative::create([
        'village_id' => $this->village->id,
        'slug' => 'koperasi-address-'.uniqid(),
        'name' => 'Koperasi Alamat',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Alamat',
        'member_number' => 'M-ADDRESS-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->address = MemberAddress::create([
        'member_id' => $this->member->id,
        'label' => 'Rumah',
        'recipient_name' => 'Anggota Alamat',
        'recipient_phone' => '081234567890',
        'address' => 'Jl. Melati No. 1',
        'village_id' => $this->village->id,
        'postal_code' => '15214',
        'latitude' => -6.12345678,
        'longitude' => 106.12345678,
        'notes' => 'Pagar hijau',
        'is_primary' => true,
        'is_active' => true,
    ]);
});

it('mengunci kontrak daftar alamat dengan meta.pagination dan relasi wilayah', function () {
    Model::preventLazyLoading();

    $response = $this->actingAs($this->user)->getJson('/api/member-addresses');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.addresses.0.label', 'Rumah')
        ->assertJsonPath('data.addresses.0.province.name', 'Banten')
        ->assertJsonPath('data.addresses.0.regency.name', 'Tangerang')
        ->assertJsonPath('data.addresses.0.district.name', 'Kosambi')
        ->assertJsonPath('data.addresses.0.village.name', 'Salembaran')
        ->assertJsonStructure([
            'data' => [
                'addresses' => [
                    [
                        'id',
                        'label',
                        'recipient_name',
                        'recipient_phone',
                        'address',
                        'province' => ['id', 'name'],
                        'regency' => ['id', 'name'],
                        'district' => ['id', 'name'],
                        'village' => ['id', 'name'],
                        'postal_code',
                        'latitude',
                        'longitude',
                        'notes',
                        'is_primary',
                        'is_active',
                        'full_address',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.addresses.0.created_at'))->toEndWith('Z')
        ->and($response->json('data.addresses.0.updated_at'))->toEndWith('Z');
});

it('memfilter daftar alamat dan menolak filter tidak valid', function () {
    MemberAddress::create([
        'member_id' => $this->member->id,
        'label' => 'Kantor',
        'recipient_name' => 'Anggota Alamat',
        'recipient_phone' => '081234567890',
        'address' => 'Jl. Kantor No. 2',
        'village_id' => $this->village->id,
        'is_primary' => false,
        'is_active' => false,
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member-addresses?status=inactive&per_page=10')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.addresses')
        ->assertJsonPath('data.addresses.0.label', 'Kantor');

    $this->actingAs($this->user)
        ->getJson('/api/member-addresses?status=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['status']]);
});

it('mengunci kontrak detail alamat dan code not found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/member-addresses/'.$this->address->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $this->address->id)
        ->assertJsonPath('data.full_address', 'Jl. Melati No. 1, Salembaran 15214 (Pagar hijau)');

    $this->actingAs($this->user)
        ->getJson('/api/member-addresses/999999')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'member_address.not_found')
        ->assertJsonMissingPath('errors');
});

it('membuat alamat dan memindahkan alamat utama secara atomik', function () {
    $response = $this->actingAs($this->user)->postJson('/api/member-addresses', [
        'label' => 'Kantor',
        'recipient_name' => 'Penerima Kantor',
        'recipient_phone' => '081200000001',
        'address' => 'Jl. Kantor No. 2',
        'village_id' => $this->village->id,
        'postal_code' => '15215',
        'is_primary' => true,
        'is_active' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.label', 'Kantor')
        ->assertJsonPath('data.is_primary', true)
        ->assertJsonPath('data.province.name', 'Banten');

    expect($response->json('data.created_at'))->toEndWith('Z');

    $this->assertDatabaseHas('member_addresses', [
        'id' => $this->address->id,
        'is_primary' => false,
    ]);
    $this->assertDatabaseHas('member_addresses', [
        'id' => $response->json('data.id'),
        'member_id' => $this->member->id,
        'is_primary' => true,
    ]);
});

it('mengembalikan validation_failed untuk payload alamat tidak valid', function () {
    $this->actingAs($this->user)
        ->postJson('/api/member-addresses', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure([
            'errors' => [
                'label',
                'recipient_name',
                'recipient_phone',
                'address',
                'village_id',
            ],
        ]);
});

it('menolak alamat utama yang tidak aktif', function () {
    $this->actingAs($this->user)
        ->postJson('/api/member-addresses', [
            'label' => 'Gudang',
            'recipient_name' => 'Penerima Gudang',
            'recipient_phone' => '081200000002',
            'address' => 'Jl. Gudang No. 3',
            'village_id' => $this->village->id,
            'is_primary' => true,
            'is_active' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_address.primary_must_be_active');

    $this->assertDatabaseMissing('member_addresses', [
        'label' => 'Gudang',
        'member_id' => $this->member->id,
    ]);
});

it('memperbarui alamat dan menonaktifkan status utama bila alamat dinonaktifkan', function () {
    $response = $this->actingAs($this->user)->putJson('/api/member-addresses/'.$this->address->id, [
        'label' => 'Rumah Baru',
        'is_active' => false,
    ]);

    $response->assertSuccessful()
        ->assertJsonPath('data.label', 'Rumah Baru')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.is_primary', false);

    $this->assertDatabaseHas('member_addresses', [
        'id' => $this->address->id,
        'label' => 'Rumah Baru',
        'is_active' => false,
        'is_primary' => false,
    ]);
});

it('menjadikan alamat aktif sebagai alamat utama', function () {
    $secondaryAddress = MemberAddress::create([
        'member_id' => $this->member->id,
        'label' => 'Kantor',
        'recipient_name' => 'Anggota Alamat',
        'recipient_phone' => '081234567890',
        'address' => 'Jl. Kantor No. 2',
        'village_id' => $this->village->id,
        'is_primary' => false,
        'is_active' => true,
    ]);

    $this->actingAs($this->user)
        ->postJson('/api/member-addresses/'.$secondaryAddress->id.'/set-primary')
        ->assertSuccessful()
        ->assertJsonPath('data.id', $secondaryAddress->id)
        ->assertJsonPath('data.is_primary', true);

    $this->assertDatabaseHas('member_addresses', [
        'id' => $this->address->id,
        'is_primary' => false,
    ]);
    $this->assertDatabaseHas('member_addresses', [
        'id' => $secondaryAddress->id,
        'is_primary' => true,
    ]);
});

it('menolak alamat tidak aktif sebagai alamat utama dengan code stabil', function () {
    $this->address->update([
        'is_primary' => false,
        'is_active' => false,
    ]);

    $this->actingAs($this->user)
        ->postJson('/api/member-addresses/'.$this->address->id.'/set-primary')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_address.inactive');
});

it('menghapus alamat yang tidak digunakan pesanan aktif', function () {
    $this->actingAs($this->user)
        ->deleteJson('/api/member-addresses/'.$this->address->id)
        ->assertSuccessful()
        ->assertJsonPath('message', 'Alamat berhasil dihapus');

    $this->assertSoftDeleted('member_addresses', [
        'id' => $this->address->id,
    ]);
});

it('menolak penghapusan alamat yang dipakai pesanan aktif dan melakukan rollback', function () {
    Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'order_number' => 'ORD-ADDRESS-001',
        'subtotal' => 100000,
        'discount' => 0,
        'delivery_fee' => 10000,
        'admin_fee' => 0,
        'total_amount' => 110000,
        'delivery_type' => 'delivery',
        'delivery_address_id' => $this->address->id,
        'status' => 'pending',
        'order_date' => '2026-07-21',
    ]);

    $this->actingAs($this->user)
        ->deleteJson('/api/member-addresses/'.$this->address->id)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_address.in_use');

    $this->assertDatabaseHas('member_addresses', [
        'id' => $this->address->id,
        'deleted_at' => null,
    ]);
});

it('tidak dapat mengakses alamat milik anggota lain', function () {
    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-ADDRESS-002',
        'membership_status' => 'active',
        'phone' => '081200000003',
    ]);
    $otherAddress = MemberAddress::create([
        'member_id' => $otherMember->id,
        'label' => 'Rumah Lain',
        'recipient_name' => 'Anggota Lain',
        'recipient_phone' => '081200000003',
        'address' => 'Jl. Lain No. 4',
        'village_id' => $this->village->id,
        'is_primary' => true,
        'is_active' => true,
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member-addresses/'.$otherAddress->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'member_address.not_found');

    $this->actingAs($this->user)
        ->putJson('/api/member-addresses/'.$otherAddress->id, ['label' => 'Diambil Alih'])
        ->assertNotFound()
        ->assertJsonPath('code', 'member_address.not_found');
});

it('men-null-kan delivery_address_id saat alamat dihapus permanen, tanpa menghapus order', function () {
    $order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'order_number' => 'ORD-ADDRESS-002',
        'subtotal' => 100000,
        'discount' => 0,
        'delivery_fee' => 10000,
        'admin_fee' => 0,
        'total_amount' => 110000,
        'delivery_type' => 'delivery',
        'delivery_address_id' => $this->address->id,
        'status' => 'completed',
        'order_date' => '2026-07-21',
    ]);

    $this->address->forceDelete();

    $this->assertDatabaseHas('orders', [
        'id' => $order->id,
        'delivery_address_id' => null,
    ]);
    $this->assertDatabaseMissing('member_addresses', [
        'id' => $this->address->id,
    ]);
});
