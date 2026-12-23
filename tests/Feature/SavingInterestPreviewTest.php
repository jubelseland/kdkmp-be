<?php

use App\Enums\CooperativeType;
use App\Enums\SavingInterestBasis;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingInterestService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-15 10:00:00');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-hitung-jasa-'.uniqid(),
        'name' => 'Koperasi Hitung Jasa',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->type = fn (string $name, float $rate = 12): SavingType => SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => $name,
        'code' => 'T'.uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
        'interest_rate' => $rate,
    ]);
    $this->voluntary = ($this->type)('Simpanan Sukarela');

    $this->member = fn (string $name): Member => Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => $name,
        'member_number' => 'M-'.uniqid(),
        'membership_status' => 'active',
        'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    $this->account = function (Member $member, SavingType $type, int $balance, array $history = []) use ($paymentMethod): SavingAccount {
        $account = SavingAccount::updateOrCreate(
            ['member_id' => $member->id, 'saving_type_id' => $type->id],
            [
                'cooperative_id' => $this->cooperative->id,
                'account_number' => 'SA-'.uniqid(),
                'balance' => $balance,
                'total_deposits' => $balance,
                'total_withdrawals' => 0,
            ],
        );

        SavingTransaction::withoutEvents(function () use ($history, $account, $paymentMethod): void {
            foreach ($history as [$date, $transactionType, $amount]) {
                SavingTransaction::create([
                    'cooperative_id' => $this->cooperative->id,
                    'saving_account_id' => $account->id,
                    'payment_method_id' => $paymentMethod->id,
                    'transaction_type' => $transactionType,
                    'amount' => $amount,
                    'balance_before' => 0,
                    'balance_after' => 0,
                    'confirmation_status' => 'confirmed',
                    'reference_number' => 'TRX'.uniqid(),
                    'transaction_date' => $date,
                ]);
            }
        });

        return $account;
    };

    $this->preview = fn (string $month = '2026-02'): array => app(SavingInterestService::class)
        ->preview($this->cooperative->id, CarbonImmutable::parse($month.'-01'));
});

it('menghitung jasa sesuai dasar saldo yang dipilih', function (SavingInterestBasis $basis, float $expected): void {
    $this->voluntary->update(['interest_basis' => $basis]);
    // Februari: 200 ribu selama 14 hari, lalu 3 juta selama 14 hari.
    ($this->account)(($this->member)('Anggota Satu'), $this->voluntary, 2_000_000, [
        ['2026-02-15', 'sukarela', 2_800_000],
        ['2026-03-05', 'penarikan', 1_000_000],
    ]);

    $preview = ($this->preview)();

    expect($preview['rows'])->toHaveCount(1)
        ->and($preview['rows'][0]['gross'])->toBe($expected);
})->with([
    'rata-rata harian' => [SavingInterestBasis::DailyAverage, 16000.0],
    'saldo terendah' => [SavingInterestBasis::LowestBalance, 2000.0],
    'akhir bulan' => [SavingInterestBasis::MonthEnd, 30000.0],
]);

it('memotong pajak atas seluruh jasa anggota bila lewat Rp240.000 sebulan', function (): void {
    $single = ($this->member)('Anggota Besar');
    ($this->account)($single, $this->voluntary, 30_000_000);
    $split = ($this->member)('Anggota Dua Rekening');
    ($this->account)($split, $this->voluntary, 13_000_000);
    ($this->account)($split, ($this->type)('Simpanan Lain'), 13_000_000);
    $atLimit = ($this->member)('Anggota Pas Batas');
    ($this->account)($atLimit, $this->voluntary, 24_000_000);

    $members = ($this->preview)()['members'];

    expect($members[$single->id])->toMatchArray(['gross' => 300000.0, 'tax' => 30000.0, 'net' => 270000.0])
        ->and($members[$split->id])->toMatchArray(['gross' => 260000.0, 'tax' => 26000.0, 'net' => 234000.0])
        ->and($members[$atLimit->id])->toMatchArray(['gross' => 240000.0, 'tax' => 0.0, 'net' => 240000.0]);
});

it('mengabaikan jenis tanpa tarif dan tidak menyimpan apa pun', function (): void {
    $account = ($this->account)(($this->member)('Anggota Wajib'), ($this->type)('Simpanan Wajib', 0), 5_000_000);

    $preview = ($this->preview)();

    expect($preview['rows'])->toBe([])
        ->and(SavingTransaction::count())->toBe(0)
        ->and((float) $account->fresh()->balance)->toBe(5_000_000.0);
});

it('menolak bulan yang belum berakhir', function (): void {
    ($this->preview)('2026-03');
})->throws(Exception::class, 'belum berakhir');

it('menampilkan pratinjau jasa dari halaman transaksi simpanan', function (): void {
    ($this->account)(($this->member)('Anggota Satu'), $this->voluntary, 1_000_000);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);

    Livewire::test(ListSavingTransactions::class)
        ->mountAction('processInterest')
        ->assertMountedActionModalSee(['Anggota Satu', 'Rp 10.000']);
});
