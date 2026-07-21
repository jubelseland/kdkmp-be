<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-resign-'.uniqid(),
        'name' => 'Koperasi Resign',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Anggota Resign',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Resign',
        'member_number' => 'M-RESIGN-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->admin = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Admin Koperasi',
    ]);

    $this->resignation = MemberResignation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'resignation_number' => 'RES-CONTRACT-001',
        'reason' => 'Pindah tempat tinggal ke luar kota',
        'status' => 'pending',
        'request_date' => '2026-07-20',
    ]);
});

it('mengunci kontrak daftar resign dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/resignations');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.resignations.0.resignation_number', 'RES-CONTRACT-001')
        ->assertJsonPath('data.resignations.0.request_date', '2026-07-20')
        ->assertJsonStructure([
            'data' => [
                'resignations' => [
                    [
                        'id',
                        'resignation_number',
                        'reason',
                        'status',
                        'request_date',
                        'approval_date',
                        'approval_notes',
                        'resign_date',
                        'approved_by',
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

    expect($response->json('data.resignations.0.created_at'))->toEndWith('Z')
        ->and($response->json('data.resignations.0.updated_at'))->toEndWith('Z');
});

it('memfilter daftar resign dan menolak filter tidak valid', function () {
    MemberResignation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'resignation_number' => 'RES-CONTRACT-002',
        'reason' => 'Sudah tidak aktif sebagai anggota koperasi',
        'status' => 'approved',
        'request_date' => '2026-07-10',
        'approval_date' => '2026-07-11',
        'approved_by' => $this->admin->id,
        'resign_date' => '2026-07-11',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/resignations?status=approved&per_page=10')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.resignations')
        ->assertJsonPath('data.resignations.0.status', 'approved')
        ->assertJsonPath('data.resignations.0.approved_by.name', 'Admin Koperasi');

    $this->actingAs($this->user)
        ->getJson('/api/resignations?status=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['status']]);
});

it('mengunci kontrak detail resign dan code not found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/resignations/'.$this->resignation->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $this->resignation->id)
        ->assertJsonPath('data.member.member_number', 'M-RESIGN-001')
        ->assertJsonPath('data.member.full_name', 'Anggota Resign')
        ->assertJsonPath('data.request_date', '2026-07-20');

    $this->actingAs($this->user)
        ->getJson('/api/resignations/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'resignation.not_found')
        ->assertJsonMissingPath('errors');
});

it('membuat pengajuan resign baru setelah pending dibatalkan', function () {
    $this->actingAs($this->user)
        ->putJson('/api/resignations/'.$this->resignation->id.'/cancel')
        ->assertSuccessful()
        ->assertJsonPath('message', 'Pengajuan pengunduran diri berhasil dibatalkan')
        ->assertJsonMissingPath('data');

    $this->assertSoftDeleted('member_resignations', [
        'id' => $this->resignation->id,
    ]);

    $response = $this->actingAs($this->user)->postJson('/api/resignations', [
        'reason' => 'Pindah ke kota lain dan tidak aktif lagi',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.reason', 'Pindah ke kota lain dan tidak aktif lagi')
        ->assertJsonStructure([
            'data' => [
                'id',
                'resignation_number',
                'reason',
                'status',
                'request_date',
                'created_at',
            ],
        ]);

    expect($response->json('data.created_at'))->toEndWith('Z')
        ->and($response->json('data.request_date'))->toMatch('/^\d{4}-\d{2}-\d{2}$/');

    $this->assertDatabaseHas('member_resignations', [
        'id' => $response->json('data.id'),
        'member_id' => $this->member->id,
        'status' => 'pending',
    ]);
});

it('mengembalikan validation_failed untuk alasan resign tidak valid', function () {
    $this->actingAs($this->user)
        ->postJson('/api/resignations', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['reason']]);

    $this->actingAs($this->user)
        ->postJson('/api/resignations', ['reason' => 'pendek'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['reason']]);
});

it('menolak pengajuan baru jika masih ada pending', function () {
    $this->actingAs($this->user)
        ->postJson('/api/resignations', [
            'reason' => 'Alasan kedua yang cukup panjang untuk validasi',
        ])
        ->assertStatus(400)
        ->assertJsonPath('code', 'resignation.pending_exists');
});

it('menolak pengajuan baru jika anggota sudah resigned', function () {
    $this->resignation->delete();
    $this->member->update(['membership_status' => 'resigned']);

    $this->actingAs($this->user)
        ->postJson('/api/resignations', [
            'reason' => 'Mencoba mengajukan ulang setelah resign',
        ])
        ->assertStatus(400)
        ->assertJsonPath('code', 'resignation.already_resigned');
});

it('menolak pembatalan resign yang tidak pending', function () {
    $this->resignation->update([
        'status' => 'approved',
        'approval_date' => '2026-07-21',
        'approved_by' => $this->admin->id,
        'resign_date' => '2026-07-21',
    ]);

    $this->actingAs($this->user)
        ->putJson('/api/resignations/'.$this->resignation->id.'/cancel')
        ->assertNotFound()
        ->assertJsonPath('code', 'resignation.not_found');

    $this->assertDatabaseHas('member_resignations', [
        'id' => $this->resignation->id,
        'status' => 'approved',
        'deleted_at' => null,
    ]);
});

it('tidak dapat mengakses resign milik anggota lain', function () {
    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-RESIGN-002',
        'membership_status' => 'active',
        'phone' => '081200000003',
    ]);
    $otherResignation = MemberResignation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $otherMember->id,
        'resignation_number' => 'RES-CONTRACT-OTHER',
        'reason' => 'Alasan milik anggota lain yang cukup panjang',
        'status' => 'pending',
        'request_date' => '2026-07-20',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/resignations/'.$otherResignation->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'resignation.not_found');

    $this->actingAs($this->user)
        ->putJson('/api/resignations/'.$otherResignation->id.'/cancel')
        ->assertNotFound()
        ->assertJsonPath('code', 'resignation.not_found');
});
