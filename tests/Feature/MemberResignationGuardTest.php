<?php

use App\Enums\CooperativeType;
use App\Exceptions\MemberResignationOperationException;
use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkApproveMemberAction;
use App\Filament\Resources\Members\Actions\BulkRejectMemberAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\User;
use App\Services\MemberResignationService;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-keluar-'.uniqid(),
        'name' => 'Koperasi Keluar',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Keluar',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
});

function makeMemberLoan(Member $member, string $status): Loan
{
    $type = LoanType::create([
        'cooperative_id' => $member->cooperative_id,
        'name' => 'Pinjaman Uji',
        'code' => 'UJI-'.uniqid(),
        'min_amount' => 1000,
        'max_amount' => 10000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);

    return Loan::withoutEvents(fn (): Loan => Loan::create([
        'cooperative_id' => $member->cooperative_id,
        'member_id' => $member->id,
        'loan_type_id' => $type->id,
        'loan_number' => 'LOAN-'.uniqid(),
        'amount' => 1000000,
        'term_months' => 10,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'total_loan_amount' => 1100000,
        'application_date' => now()->toDateString(),
        'purpose' => 'Uji',
        'status' => $status,
    ]));
}

it('menolak pengajuan keluar selama masih ada pinjaman', function (string $status): void {
    makeMemberLoan($this->member, $status);

    $this->actingAs($this->user)
        ->postJson('/api/resignations', ['reason' => 'Pindah ke luar kota untuk bekerja'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'resignation.has_loan');

    expect(MemberResignation::count())->toBe(0);
})->with(['pending', 'approved', 'active', 'defaulted']);

it('tidak menyetujui pengunduran diri selama masih ada pinjaman', function (): void {
    $resignation = app(MemberResignationService::class)->store($this->member, ['reason' => 'Pindah ke luar kota']);
    makeMemberLoan($this->member, 'active');

    expect(fn () => app(MemberResignationService::class)->approve($resignation, $this->user->id))
        ->toThrow(MemberResignationOperationException::class);

    expect($this->member->fresh()->membership_status)->toBe('active')
        ->and($resignation->fresh()->status)->toBe('pending');
});

it('mengizinkan keluar setelah pinjaman selesai atau batal', function (string $status): void {
    makeMemberLoan($this->member, $status);

    $this->actingAs($this->user)
        ->postJson('/api/resignations', ['reason' => 'Pindah ke luar kota untuk bekerja'])
        ->assertSuccessful();
})->with(['completed', 'rejected', 'cancelled']);

it('tidak menyetujui pengunduran diri yang sama dua kali', function (): void {
    $service = app(MemberResignationService::class);
    $resignation = $service->store($this->member, ['reason' => 'Pindah ke luar kota']);
    $resignation->update(['status' => 'rejected']);

    expect(fn () => $service->approve($resignation, $this->user->id))
        ->toThrow(MemberResignationOperationException::class);
});

it('menyembunyikan tombol persetujuan anggota dari peran tanpa izin ubah', function (string $action): void {
    $this->actingAs($this->user);
    $this->member->update(['membership_status' => 'pending']);

    $button = $action::make()->record($this->member);

    expect($button->isAuthorized())->toBeFalse();
})->with([ApproveMemberAction::class, RejectMemberAction::class, BulkApproveMemberAction::class, BulkRejectMemberAction::class]);
