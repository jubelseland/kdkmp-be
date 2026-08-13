<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingObligations\Pages\ListSavingObligations;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
});

it('menolak tandai lunas jika belum ada metode pembayaran aktif', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-mark-paid-'.$suffix,
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Mark Paid',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $wajib = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-MP-'.$suffix,
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201010101890001',
        'full_name' => 'Anggota Test',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '08123',
        'membership_status' => 'active',
    ]);

    SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $wajib->id,
        'account_number' => 'ACC-MP-'.$suffix,
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $obligation = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $wajib->id,
        'period_year' => 2026,
        'period_month' => 1,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs($user);

    Livewire::test(ListSavingObligations::class)
        ->selectTableRecords([$obligation])
        ->callAction(TestAction::make('mark_paid')->table()->bulk())
        ->assertNotified();

    expect($obligation->refresh()->status)->toBe('pending');
});
