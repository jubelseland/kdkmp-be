<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-status-'.uniqid(),
        'name' => 'Koperasi Status',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Status',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
});

function setMemberStatus(Member $member, string $status): void
{
    $member->update(['membership_status' => $status]);
}

it('menutup layanan anggota bagi yang belum atau tidak lagi menjadi anggota', function (string $status, string $method, string $url): void {
    setMemberStatus($this->member, $status);

    $this->actingAs($this->user)
        ->json($method, $url)
        ->assertForbidden()
        ->assertJsonPath('code', 'member.not_active');
})->with(['pending', 'inactive'])->with([
    'daftar rekening simpanan' => ['GET', '/api/savings/accounts'],
    'setor simpanan' => ['POST', '/api/savings/deposit'],
    'bayar tagihan' => ['POST', '/api/savings/obligations/pay'],
    'tarik simpanan' => ['POST', '/api/savings/withdrawals'],
    'daftar pinjaman' => ['GET', '/api/loans'],
    'ajukan pinjaman' => ['POST', '/api/loans'],
    'buka tabungan program' => ['POST', '/api/program-accounts'],
    'SHU' => ['GET', '/api/member/shu'],
    'ajukan keluar' => ['POST', '/api/resignations'],
]);

it('membolehkan anggota yang sudah keluar melihat riwayat tanpa bertransaksi', function (): void {
    setMemberStatus($this->member, 'resigned');

    $this->actingAs($this->user)->getJson('/api/loans')->assertSuccessful();
    $this->actingAs($this->user)->getJson('/api/savings/accounts')->assertSuccessful();

    foreach (['/api/loans', '/api/savings/obligations/pay', '/api/savings/withdrawals', '/api/resignations'] as $url) {
        $this->actingAs($this->user)->postJson($url)->assertForbidden()->assertJsonPath('code', 'member.not_active');
    }
});

it('membolehkan anggota yang ditangguhkan membayar kewajiban saja', function (): void {
    setMemberStatus($this->member, 'suspended');

    $this->actingAs($this->user)->getJson('/api/loans')->assertSuccessful();

    // Lolos penjagaan status, lalu ditolak validasi karena isinya kosong.
    foreach (['/api/savings/obligations/pay', '/api/loans/1/payments', '/api/program-accounts/1/transactions/deposit'] as $url) {
        $this->actingAs($this->user)->postJson($url)->assertUnprocessable();
    }

    foreach (['/api/loans', '/api/savings/deposit', '/api/savings/withdrawals', '/api/program-accounts'] as $url) {
        $this->actingAs($this->user)->postJson($url)->assertForbidden()->assertJsonPath('code', 'member.suspended');
    }
});

it('tetap membuka belanja untuk status apa pun', function (string $status): void {
    setMemberStatus($this->member, $status);

    $this->actingAs($this->user)->getJson('/api/cart')->assertSuccessful();
    $this->actingAs($this->user)->getJson('/api/orders')->assertSuccessful();
})->with(['pending', 'inactive', 'suspended', 'resigned', 'active']);

it('menerapkan penjagaan yang sama pada /api/v1', function (): void {
    setMemberStatus($this->member, 'suspended');

    $this->actingAs($this->user)
        ->withHeader('Idempotency-Key', (string) str()->uuid())
        ->postJson('/api/v1/savings/obligations/pay')
        ->assertUnprocessable();

    setMemberStatus($this->member, 'pending');
    $this->user->unsetRelation('member');

    $this->actingAs($this->user)
        ->withHeader('Idempotency-Key', (string) str()->uuid())
        ->postJson('/api/v1/savings/obligations/pay')
        ->assertForbidden()
        ->assertJsonPath('code', 'member.not_active');
});
