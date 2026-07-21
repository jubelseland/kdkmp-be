<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-'.uniqid(),
        'name' => 'Koperasi SHU',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Anggota SHU',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota SHU',
        'member_number' => 'M-SHU-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2024,
        'period_start_date' => '2024-01-01',
        'period_end_date' => '2024-12-31',
        'shu_amount' => 50000000,
        'status' => 'closed',
        'notes' => 'Catatan periode 2024',
    ]);

    $this->distribution = ShuDistribution::create([
        'cooperative_id' => $this->cooperative->id,
        'shu_period_id' => $this->period->id,
        'member_id' => $this->member->id,
        'jasa_modal_amount' => 500000.40,
        'jasa_usaha_amount' => 750000.60,
        'total_amount' => 1250001,
        'status' => 'paid',
        'notes' => 'Pencairan SHU 2024',
        'approved_at' => '2025-01-15 10:30:00',
        'paid_at' => '2025-01-20 14:00:00',
    ]);
});

it('mengunci kontrak daftar SHU dengan meta.pagination dan summary', function () {
    $response = $this->actingAs($this->user)->getJson('/api/member/shu');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.distributions.0.id', $this->distribution->id)
        ->assertJsonPath('data.distributions.0.jasa_modal_amount', 500000)
        ->assertJsonPath('data.distributions.0.jasa_usaha_amount', 750001)
        ->assertJsonPath('data.distributions.0.total_amount', 1250001)
        ->assertJsonPath('data.distributions.0.status', 'paid')
        ->assertJsonPath('data.distributions.0.status_label', 'Sudah Dibayar')
        ->assertJsonPath('data.distributions.0.shu_period.period_year', 2024)
        ->assertJsonPath('data.distributions.0.shu_period.period_start_date', '2024-01-01')
        ->assertJsonPath('data.distributions.0.shu_period.period_end_date', '2024-12-31')
        ->assertJsonPath('data.distributions.0.shu_period.period_label', 'SHU Tahun 2024')
        ->assertJsonMissingPath('data.distributions.0.shu_period.notes')
        ->assertJsonPath('data.summary.total_distributions', 1)
        ->assertJsonPath('data.summary.total_amount', 1250001)
        ->assertJsonPath('data.summary.by_status.paid', 1250001)
        ->assertJsonPath('data.summary.by_year.2024.count', 1)
        ->assertJsonStructure([
            'data' => [
                'distributions' => [
                    [
                        'id',
                        'jasa_modal_amount',
                        'jasa_usaha_amount',
                        'total_amount',
                        'status',
                        'status_label',
                        'notes',
                        'approved_at',
                        'paid_at',
                        'created_at',
                        'shu_period' => [
                            'id',
                            'period_year',
                            'period_start_date',
                            'period_end_date',
                            'period_label',
                            'shu_amount',
                            'status',
                        ],
                    ],
                ],
                'summary' => [
                    'total_jasa_modal',
                    'total_jasa_usaha',
                    'total_amount',
                    'total_distributions',
                    'by_status' => ['pending', 'approved', 'paid'],
                    'by_year',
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

    expect($response->json('data.distributions.0.approved_at'))->toEndWith('Z')
        ->and($response->json('data.distributions.0.paid_at'))->toEndWith('Z')
        ->and($response->json('data.distributions.0.created_at'))->toEndWith('Z');
});

it('memfilter daftar SHU dan menolak filter tidak valid', function () {
    $period2023 = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2023,
        'period_start_date' => '2023-01-01',
        'period_end_date' => '2023-12-31',
        'shu_amount' => 10000000,
        'status' => 'closed',
    ]);

    ShuDistribution::create([
        'cooperative_id' => $this->cooperative->id,
        'shu_period_id' => $period2023->id,
        'member_id' => $this->member->id,
        'jasa_modal_amount' => 100000,
        'jasa_usaha_amount' => 200000,
        'total_amount' => 300000,
        'status' => 'pending',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member/shu?status=paid&year=2024&per_page=10')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.distributions')
        ->assertJsonPath('data.distributions.0.status', 'paid')
        ->assertJsonPath('data.distributions.0.shu_period.period_year', 2024);

    $this->actingAs($this->user)
        ->getJson('/api/member/shu?status=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['status']]);

    $this->actingAs($this->user)
        ->getJson('/api/member/shu?year=1999')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['year']]);
});

it('mengunci kontrak detail SHU dan code not found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/member/shu/'.$this->distribution->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $this->distribution->id)
        ->assertJsonPath('data.notes', 'Pencairan SHU 2024')
        ->assertJsonPath('data.shu_period.notes', 'Catatan periode 2024')
        ->assertJsonPath('data.shu_period.period_label', 'SHU Tahun 2024')
        ->assertJsonStructure([
            'data' => [
                'id',
                'jasa_modal_amount',
                'jasa_usaha_amount',
                'total_amount',
                'status',
                'status_label',
                'notes',
                'approved_at',
                'paid_at',
                'created_at',
                'shu_period' => [
                    'id',
                    'period_year',
                    'period_start_date',
                    'period_end_date',
                    'period_label',
                    'shu_amount',
                    'status',
                    'notes',
                ],
            ],
        ]);

    expect($this->actingAs($this->user)->getJson('/api/member/shu/'.$this->distribution->id)->json('data.paid_at'))
        ->toEndWith('Z');

    $this->actingAs($this->user)
        ->getJson('/api/member/shu/999999')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Distribusi SHU tidak ditemukan')
        ->assertJsonPath('code', 'shu.not_found');
});

it('mengunci kontrak ringkasan SHU tanpa lazy load', function () {
    $period2023 = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2023,
        'period_start_date' => '2023-01-01',
        'period_end_date' => '2023-12-31',
        'shu_amount' => 10000000,
        'status' => 'closed',
    ]);

    ShuDistribution::create([
        'cooperative_id' => $this->cooperative->id,
        'shu_period_id' => $period2023->id,
        'member_id' => $this->member->id,
        'jasa_modal_amount' => 100000,
        'jasa_usaha_amount' => 200000,
        'total_amount' => 300000,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/member/shu/summary');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.total_distributions', 2)
        ->assertJsonPath('data.total_amount', 1550001)
        ->assertJsonPath('data.by_status.pending', 300000)
        ->assertJsonPath('data.by_status.paid', 1250001)
        ->assertJsonPath('data.by_year.2023.count', 1)
        ->assertJsonPath('data.by_year.2024.count', 1)
        ->assertJsonStructure([
            'data' => [
                'total_jasa_modal',
                'total_jasa_usaha',
                'total_amount',
                'total_distributions',
                'by_status' => ['pending', 'approved', 'paid'],
                'by_year',
            ],
        ]);
});

it('tidak menampilkan distribusi anggota lain', function () {
    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-SHU-002',
        'membership_status' => 'active',
        'phone' => '081298765432',
    ]);

    $otherDistribution = ShuDistribution::create([
        'cooperative_id' => $this->cooperative->id,
        'shu_period_id' => $this->period->id,
        'member_id' => $otherMember->id,
        'jasa_modal_amount' => 111,
        'jasa_usaha_amount' => 222,
        'total_amount' => 333,
        'status' => 'approved',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member/shu')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.distributions')
        ->assertJsonPath('data.distributions.0.id', $this->distribution->id);

    $this->actingAs($this->user)
        ->getJson('/api/member/shu/'.$otherDistribution->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'shu.not_found');
});
