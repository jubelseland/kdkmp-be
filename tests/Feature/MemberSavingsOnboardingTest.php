<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeMenu;
use App\Models\Cooperative;
use App\Models\User;
use Database\Seeders\CooperativeOnboardingSeeder;
use Database\Seeders\MemberSavingsOnboardingSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Wallacemartinss\FilamentOnboarding\Facades\Onboarding;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingFlow;
use Wallacemartinss\FilamentOnboarding\States\FlowState;

function savingsJourney(User $user, Cooperative $cooperative): FlowState
{
    return Onboarding::for($user, $cooperative)
        ->flow(MemberSavingsOnboardingSeeder::flowKey('koperasi'), 'koperasi');
}

function insertSavingType(Cooperative $cooperative, bool $isMonthly): int
{
    return DB::table('saving_types')->insertGetId([
        'cooperative_id' => $cooperative->id,
        'name' => $isMonthly ? 'Simpanan Wajib' : 'Simpanan Sukarela',
        'code' => ($isMonthly ? 'WAJIB-' : 'SUKA-').uniqid(),
        'minimum_amount' => 10000,
        'is_auto_generate_monthly' => $isMonthly,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function insertSavingTransaction(Cooperative $cooperative, string $type, string $status): void
{
    DB::table('saving_transactions')->insert([
        'cooperative_id' => $cooperative->id,
        'reference_number' => 'TRX-'.uniqid(),
        'transaction_type' => $type,
        'amount' => 50000,
        'balance_before' => 0,
        'balance_after' => 50000,
        'payment_method_id' => 1,
        'transaction_date' => '2026-11-01',
        'confirmation_status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function insertSavingObligation(Cooperative $cooperative, int $savingTypeId, string $status): void
{
    DB::table('saving_obligations')->insert([
        'cooperative_id' => $cooperative->id,
        'member_id' => 1,
        'saving_type_id' => $savingTypeId,
        'period_year' => 2026,
        'period_month' => 11,
        'obligated_amount' => 50000,
        'remaining_amount' => $status === 'paid' ? 0 : 50000,
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Simpanan',
        'slug' => 'koperasi-simpanan-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
});

it('memasang panduan anggota dan simpanan setelah persiapan di tiap panel', function (): void {
    foreach (CooperativeMenu::PANELS as $panelId) {
        $savings = OnboardingFlow::query()->withCount('steps')->where('key', MemberSavingsOnboardingSeeder::flowKey($panelId))->first();
        $preparation = OnboardingFlow::query()->where('key', CooperativeOnboardingSeeder::flowKey($panelId))->first();

        expect($savings)->not->toBeNull()
            ->and($savings->panel_id)->toBe($panelId)
            ->and($savings->steps_count)->toBe(6)
            ->and($savings->sort_order)->toBeGreaterThan($preparation->sort_order);
    }
});

it('menyembunyikan langkah tagihan bulanan bila koperasi tidak punya simpanan bulanan', function (): void {
    insertSavingType($this->cooperative, isMonthly: false);

    $flow = savingsJourney($this->user, $this->cooperative);

    expect($flow->total())->toBe(4)
        ->and($flow->step('tagihan-bulanan'))->toBeNull()
        ->and($flow->step('pembayaran-tagihan'))->toBeNull();

    insertSavingType($this->cooperative, isMonthly: true);

    expect(savingsJourney($this->user, $this->cooperative)->total())->toBe(6);
});

it('menyelesaikan langkah setoran hanya dari setoran yang sudah dikonfirmasi', function (): void {
    insertSavingTransaction($this->cooperative, 'sukarela', 'pending');
    insertSavingTransaction($this->cooperative, 'penarikan', 'confirmed');

    expect(savingsJourney($this->user, $this->cooperative)->step('setoran-simpanan')->isCompleted())->toBeFalse();

    insertSavingTransaction($this->cooperative, 'wajib', 'confirmed');

    expect(savingsJourney($this->user, $this->cooperative)->step('setoran-simpanan')->isCompleted())->toBeTrue();
});

it('menghitung tagihan bulanan dan pembayarannya dari jenis simpanan bulanan', function (): void {
    $voluntaryTypeId = insertSavingType($this->cooperative, isMonthly: false);
    $monthlyTypeId = insertSavingType($this->cooperative, isMonthly: true);

    insertSavingObligation($this->cooperative, $voluntaryTypeId, 'pending');

    $flow = savingsJourney($this->user, $this->cooperative);
    expect($flow->step('tagihan-bulanan')->isCompleted())->toBeFalse()
        ->and($flow->step('pembayaran-tagihan')->isCompleted())->toBeFalse();

    insertSavingObligation($this->cooperative, $monthlyTypeId, 'pending');

    $flow = savingsJourney($this->user, $this->cooperative);
    expect($flow->step('tagihan-bulanan')->isCompleted())->toBeTrue()
        ->and($flow->step('pembayaran-tagihan')->isCompleted())->toBeFalse();

    insertSavingObligation($this->cooperative, $monthlyTypeId, 'paid');

    expect(savingsJourney($this->user, $this->cooperative)->step('pembayaran-tagihan')->isCompleted())->toBeTrue();
});

it('menyelesaikan langkah laporan saat halaman laporan simpanan dibuka', function (): void {
    $onboarding = Onboarding::for($this->user, $this->cooperative);

    $onboarding->handleVisit("/koperasi/{$this->cooperative->slug}/saving-accounts", 'koperasi');
    expect(savingsJourney($this->user, $this->cooperative)->step('laporan-simpanan')->isCompleted())->toBeFalse();

    $onboarding->handleVisit("/koperasi/{$this->cooperative->slug}/saving-report", 'koperasi');
    expect(savingsJourney($this->user, $this->cooperative)->step('laporan-simpanan')->isCompleted())->toBeTrue();
});

it('mengarahkan langkah dan tur ke halaman simpanan panel yang benar', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative);

    $flow = savingsJourney($this->user, $this->cooperative);
    $stops = $flow->step('kenali-penarikan')->tour();

    expect($flow->step('laporan-simpanan')->url())
        ->toBe(route('filament.koperasi.pages.saving-report', ['tenant' => $this->cooperative->slug]))
        ->and($stops)->toHaveCount(2)
        ->and(array_column($stops, 'selector'))->each->not->toBeEmpty()
        ->and(array_column($stops, 'url'))->each->toBe(
            route('filament.koperasi.resources.saving-withdrawals.index', ['tenant' => $this->cooperative->slug]),
        );
});
