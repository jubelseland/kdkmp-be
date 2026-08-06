<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Province;
use App\Models\Regency;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\Store;
use App\Models\User;
use App\Models\Village;
use App\Support\CooperativeActivityRanking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function rankingLocationFixture(string $suffix): array
{
    $code = substr(preg_replace('/\D/', '', md5($suffix)).'000000', 0, 6);

    $province = Province::create(['code' => substr($code, 0, 2), 'name' => 'Provinsi '.$suffix]);
    $regency = Regency::create([
        'code' => substr($code, 0, 4),
        'name' => 'Kabupaten '.$suffix,
        'province_id' => $province->id,
    ]);
    $districtA = District::create([
        'code' => $code.'1',
        'name' => 'Kecamatan A '.$suffix,
        'regency_id' => $regency->id,
    ]);
    $districtB = District::create([
        'code' => $code.'2',
        'name' => 'Kecamatan B '.$suffix,
        'regency_id' => $regency->id,
    ]);
    $villageA = Village::create([
        'code' => $code.'101',
        'name' => 'Desa A '.$suffix,
        'district_id' => $districtA->id,
    ]);
    $villageB = Village::create([
        'code' => $code.'201',
        'name' => 'Desa B '.$suffix,
        'district_id' => $districtB->id,
    ]);

    return compact('districtA', 'districtB', 'villageA', 'villageB');
}

function makeRankingCooperative(
    string $slug,
    CooperativeType $type,
    ?int $villageId = null,
): Cooperative {
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => $villageId,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'type' => $type,
        'status' => 'active',
    ]);
}

it('meranking top koperasi berdasarkan anggota aktif', function (): void {
    $suffix = uniqid();
    $high = makeRankingCooperative('anggota-high-'.$suffix, CooperativeType::KDKMP);
    $low = makeRankingCooperative('anggota-low-'.$suffix, CooperativeType::KDKMP);
    $umum = makeRankingCooperative('anggota-umum-'.$suffix, CooperativeType::Umum);

    foreach (range(1, 3) as $i) {
        Member::create([
            'cooperative_id' => $high->id,
            'full_name' => "Anggota High {$i}",
            'member_number' => "MH-{$suffix}-{$i}",
            'membership_status' => 'active',
            'phone' => '0811'.$i,
        ]);
    }

    Member::create([
        'cooperative_id' => $high->id,
        'full_name' => 'Anggota Pending',
        'member_number' => "MP-{$suffix}",
        'membership_status' => 'pending',
        'phone' => '08119',
    ]);

    Member::create([
        'cooperative_id' => $low->id,
        'full_name' => 'Anggota Low',
        'member_number' => "ML-{$suffix}",
        'membership_status' => 'active',
        'phone' => '08118',
    ]);

    Member::create([
        'cooperative_id' => $umum->id,
        'full_name' => 'Anggota Umum',
        'member_number' => "MU-{$suffix}",
        'membership_status' => 'active',
        'phone' => '08117',
    ]);

    $ranking = app(CooperativeActivityRanking::class)
        ->topByActiveMembers(CooperativeType::KDKMP);

    expect($ranking->first()['id'])->toBe($high->id)
        ->and($ranking->first()['value'])->toBe(3)
        ->and($ranking->pluck('id')->all())->not->toContain($umum->id);
});

it('membatasi ranking ke kecamatan yang dipilih', function (): void {
    $suffix = uniqid();
    $location = rankingLocationFixture($suffix);

    $inDistrict = makeRankingCooperative(
        'district-in-'.$suffix,
        CooperativeType::KDKMP,
        $location['villageA']->id,
    );
    $outDistrict = makeRankingCooperative(
        'district-out-'.$suffix,
        CooperativeType::KDKMP,
        $location['villageB']->id,
    );

    Member::create([
        'cooperative_id' => $inDistrict->id,
        'full_name' => 'Dalam',
        'member_number' => "MD-{$suffix}",
        'membership_status' => 'active',
        'phone' => '0811',
    ]);
    Member::create([
        'cooperative_id' => $outDistrict->id,
        'full_name' => 'Luar',
        'member_number' => "MO-{$suffix}",
        'membership_status' => 'active',
        'phone' => '0812',
    ]);

    $ranking = app(CooperativeActivityRanking::class)->topByActiveMembers(
        CooperativeType::KDKMP,
        $location['districtA']->id,
    );

    expect($ranking)->toHaveCount(1)
        ->and($ranking->first()['id'])->toBe($inDistrict->id);
});

it('membatasi hasil ke top 10', function (): void {
    $suffix = uniqid();

    foreach (range(1, 12) as $i) {
        $cooperative = makeRankingCooperative("limit-{$i}-{$suffix}", CooperativeType::KDKMP);

        foreach (range(1, $i) as $memberIndex) {
            Member::create([
                'cooperative_id' => $cooperative->id,
                'full_name' => "Anggota {$i}-{$memberIndex}",
                'member_number' => "L-{$suffix}-{$i}-{$memberIndex}",
                'membership_status' => 'active',
                'phone' => '08'.$i.$memberIndex,
            ]);
        }
    }

    $ranking = app(CooperativeActivityRanking::class)
        ->topByActiveMembers(CooperativeType::KDKMP, limit: 10);

    expect($ranking)->toHaveCount(10)
        ->and($ranking->first()['value'])->toBe(12)
        ->and($ranking->last()['value'])->toBe(3);
});

it('meranking berdasarkan saldo simpanan pokok wajib sukarela', function (): void {
    $suffix = uniqid();
    $high = makeRankingCooperative('simpanan-high-'.$suffix, CooperativeType::KDKMP);
    $low = makeRankingCooperative('simpanan-low-'.$suffix, CooperativeType::KDKMP);

    $memberHigh = Member::create([
        'cooperative_id' => $high->id,
        'full_name' => 'Anggota Simpanan High',
        'member_number' => "SH-{$suffix}",
        'membership_status' => 'active',
        'phone' => '0811',
    ]);
    $memberLow = Member::create([
        'cooperative_id' => $low->id,
        'full_name' => 'Anggota Simpanan Low',
        'member_number' => "SL-{$suffix}",
        'membership_status' => 'active',
        'phone' => '0812',
    ]);

    foreach ([['Pokok', 100000], ['Wajib', 50000], ['Sukarela', 25000]] as [$name, $balance]) {
        $type = SavingType::create([
            'cooperative_id' => $high->id,
            'name' => "Simpanan {$name}",
            'code' => strtoupper($name).'-'.$suffix,
            'minimum_amount' => 0,
            'is_active' => true,
        ]);
        SavingAccount::create([
            'cooperative_id' => $high->id,
            'member_id' => $memberHigh->id,
            'saving_type_id' => $type->id,
            'account_number' => "ACC-H-{$name}-{$suffix}",
            'balance' => $balance,
            'total_deposits' => $balance,
            'total_withdrawals' => 0,
        ]);
    }

    $otherType = SavingType::create([
        'cooperative_id' => $high->id,
        'name' => 'Simpanan Berjangka',
        'code' => "BERJANGKA-{$suffix}",
        'minimum_amount' => 0,
        'is_active' => true,
    ]);
    SavingAccount::create([
        'cooperative_id' => $high->id,
        'member_id' => $memberHigh->id,
        'saving_type_id' => $otherType->id,
        'account_number' => "ACC-OTHER-{$suffix}",
        'balance' => 999999,
        'total_deposits' => 999999,
        'total_withdrawals' => 0,
    ]);

    $lowType = SavingType::create([
        'cooperative_id' => $low->id,
        'name' => 'Simpanan Pokok',
        'code' => "POKOK-L-{$suffix}",
        'minimum_amount' => 0,
        'is_active' => true,
    ]);
    SavingAccount::create([
        'cooperative_id' => $low->id,
        'member_id' => $memberLow->id,
        'saving_type_id' => $lowType->id,
        'account_number' => "ACC-L-{$suffix}",
        'balance' => 10000,
        'total_deposits' => 10000,
        'total_withdrawals' => 0,
    ]);

    $ranking = app(CooperativeActivityRanking::class)
        ->topBySavingsBalance(CooperativeType::KDKMP);

    expect($ranking->first()['id'])->toBe($high->id)
        ->and($ranking->first()['value'])->toBe(175000.0);
});

it('meranking berdasarkan piutang pinjaman aktif', function (): void {
    $suffix = uniqid();
    $high = makeRankingCooperative('loan-high-'.$suffix, CooperativeType::KDKMP);
    $low = makeRankingCooperative('loan-low-'.$suffix, CooperativeType::KDKMP);

    foreach ([[$high, 500000], [$low, 100000]] as [$cooperative, $amount]) {
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => 'Anggota Loan '.$cooperative->id,
            'member_number' => 'LN-'.$cooperative->id.'-'.$suffix,
            'membership_status' => 'active',
            'phone' => '081'.$cooperative->id,
        ]);
        $loanType = LoanType::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'Pinjaman',
            'code' => 'P-'.$cooperative->id.'-'.$suffix,
            'min_amount' => 10000,
            'max_amount' => 5000000,
            'interest_rate' => 1,
            'admin_fee' => 0,
            'provision_fee_type' => 'nominal',
            'provision_fee_value' => 0,
            'other_fee_type' => 'nominal',
            'other_fee_value' => 0,
            'penalty_rate' => 0,
            'required_documents' => [],
            'is_active' => true,
        ]);
        $bank = MemberBankAccount::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'bank_name' => 'BRI',
            'account_number' => (string) $cooperative->id,
            'account_holder_name' => $member->full_name,
            'is_active' => true,
            'is_primary' => true,
        ]);
        Loan::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'loan_type_id' => $loanType->id,
            'member_bank_account_id' => $bank->id,
            'loan_number' => 'LOAN-'.$cooperative->id.'-'.$suffix,
            'amount' => $amount,
            'interest_rate' => 1,
            'admin_fee' => 0,
            'term_months' => 2,
            'total_loan_amount' => $amount,
            'status' => 'active',
            'application_date' => now()->toDateString(),
            'purpose' => 'Usaha',
        ]);
    }

    $ranking = app(CooperativeActivityRanking::class)
        ->topByLoanPortfolio(CooperativeType::KDKMP);

    expect($ranking->first()['id'])->toBe($high->id)
        ->and($ranking->first()['value'])->toBe(500000.0);
});

it('meranking berdasarkan omset pos dan marketplace', function (): void {
    $suffix = uniqid();
    $posHigh = makeRankingCooperative('pos-high-'.$suffix, CooperativeType::KDKMP);
    $marketHigh = makeRankingCooperative('market-high-'.$suffix, CooperativeType::KDKMP);

    $cashier = User::factory()->create(['cooperative_id' => $posHigh->id]);
    $store = Store::create([
        'cooperative_id' => $posHigh->id,
        'name' => 'Toko',
        'slug' => 'toko-'.$suffix,
        'store_type' => 'grocery',
        'is_active' => true,
    ]);
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $posHigh->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    PosTransaction::create([
        'transaction_number' => 'TRX-'.$suffix,
        'store_id' => $store->id,
        'cooperative_id' => $posHigh->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethod->id,
        'subtotal' => 75000,
        'total_amount' => 75000,
        'transaction_date' => now()->toDateString(),
        'status' => 'completed',
    ]);

    $member = Member::create([
        'cooperative_id' => $marketHigh->id,
        'full_name' => 'Anggota Market',
        'member_number' => "MK-{$suffix}",
        'membership_status' => 'active',
        'phone' => '0813',
    ]);
    $orderPayment = PaymentMethod::create([
        'cooperative_id' => $marketHigh->id,
        'name' => 'Transfer',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);
    Order::create([
        'cooperative_id' => $marketHigh->id,
        'member_id' => $member->id,
        'payment_method_id' => $orderPayment->id,
        'order_number' => 'ORD-'.$suffix,
        'order_date' => now()->toDateString(),
        'status' => 'completed',
        'delivery_type' => 'pickup',
        'subtotal' => 120000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 120000,
    ]);

    $posRanking = app(CooperativeActivityRanking::class)
        ->topByPosRevenue(CooperativeType::KDKMP);
    $marketRanking = app(CooperativeActivityRanking::class)
        ->topByMarketplaceRevenue(CooperativeType::KDKMP);

    expect($posRanking->first()['id'])->toBe($posHigh->id)
        ->and($posRanking->first()['value'])->toBe(75000.0)
        ->and($marketRanking->first()['id'])->toBe($marketHigh->id)
        ->and($marketRanking->first()['value'])->toBe(120000.0);
});
