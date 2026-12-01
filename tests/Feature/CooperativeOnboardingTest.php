<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingType;
use App\Models\User;
use App\Onboarding\Conditions\CooperativeProfileCompleteCondition;
use App\Onboarding\Conditions\HasMembersCondition;
use App\Onboarding\Conditions\HasOpeningBalanceCondition;
use App\Onboarding\Conditions\HasPaymentMethodsCondition;
use App\Onboarding\Conditions\HasSavingTypesCondition;
use App\Onboarding\Conditions\HasStaffUsersCondition;
use Database\Seeders\CooperativeOnboardingSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Wallacemartinss\FilamentOnboarding\Facades\Onboarding;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingStepProgress;
use Wallacemartinss\FilamentOnboarding\States\FlowState;

function onboardingCooperative(string $name): Cooperative
{
    return Cooperative::create([
        'name' => $name,
        'slug' => str($name)->slug().'-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
}

function onboardingFlowFor(User $user, Cooperative $cooperative): FlowState
{
    return Onboarding::for($user, $cooperative)
        ->flow(CooperativeOnboardingSeeder::flowKey('koperasi'), 'koperasi');
}

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = onboardingCooperative('Koperasi Onboarding');
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
});

it('menemukan semua kondisi koperasi tanpa didaftarkan manual', function (): void {
    $keys = Onboarding::conditions()->keys();

    expect($keys)->toContain(
        'cooperative_profile_complete',
        'has_saving_types',
        'has_payment_methods',
        'has_opening_balance',
        'has_staff_users',
        'has_members',
    )->not->toContain('cooperative');
});

it('tidak pernah terpenuhi tanpa koperasi sebagai cakupan', function (string $conditionClass): void {
    expect((new $conditionClass)->isCompleted($this->user))->toBeFalse();
})->with([
    CooperativeProfileCompleteCondition::class,
    HasSavingTypesCondition::class,
    HasPaymentMethodsCondition::class,
    HasOpeningBalanceCondition::class,
    HasStaffUsersCondition::class,
    HasMembersCondition::class,
]);

it('menganggap profil lengkap hanya bila semua kolom wajib terisi', function (): void {
    $condition = new CooperativeProfileCompleteCondition;

    $this->cooperative->update(['legal_number' => 'AHU-001', 'address' => 'Jl. Desa 1', 'phone' => '0811']);
    expect($condition->isCompleted($this->user, $this->cooperative->fresh()))->toBeFalse();

    $this->cooperative->update(['logo' => 'logos/koperasi.png']);
    expect($condition->isCompleted($this->user, $this->cooperative->fresh()))->toBeTrue();
});

it('mendeteksi saldo awal hanya dari jurnal bertipe saldo awal', function (): void {
    $condition = new HasOpeningBalanceCondition;
    $journal = fn (string $type, string $number): JournalEntry => JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_number' => $number,
        'journal_date' => '2026-01-01',
        'journal_type' => $type,
        'description' => 'Jurnal tes',
    ]);

    $journal('general', 'JU-001');
    expect($condition->isCompleted($this->user, $this->cooperative))->toBeFalse();

    $journal('opening_balance', 'SA-001');
    expect($condition->isCompleted($this->user, $this->cooperative))->toBeTrue();
});

it('menghitung pengguna lain di koperasi yang sama', function (): void {
    $condition = new HasStaffUsersCondition;

    expect($condition->isCompleted($this->user, $this->cooperative))->toBeFalse();

    User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    expect($condition->isCompleted($this->user, $this->cooperative))->toBeTrue();
});

it('memulai koperasi baru dari nol dan menyelesaikan langkah sendiri saat datanya ada', function (): void {
    $flow = onboardingFlowFor($this->user, $this->cooperative);

    expect($flow)->not->toBeNull()
        ->and($flow->total())->toBe(7)
        ->and($flow->completedCount())->toBe(0)
        ->and($flow->step('kenali-kode-akun')->hasTour())->toBeTrue();

    SavingType::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Simpanan Pokok', 'code' => 'POKOK', 'minimum_amount' => 10000, 'is_active' => true]);
    PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Kas', 'type' => 'cash', 'is_active' => true]);
    Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Anggota Satu', 'member_number' => 'ONB-001', 'membership_status' => 'active', 'phone' => '0811']);

    $flow = onboardingFlowFor($this->user, $this->cooperative);

    expect($flow->step('jenis-simpanan')->isCompleted())->toBeTrue()
        ->and($flow->step('metode-pembayaran')->isCompleted())->toBeTrue()
        ->and($flow->step('anggota-pertama')->isCompleted())->toBeTrue()
        ->and($flow->step('saldo-awal')->isCompleted())->toBeFalse()
        ->and($flow->completedCount())->toBe(3);
});

it('menyimpan progres terpisah per koperasi', function (): void {
    $otherCooperative = onboardingCooperative('Koperasi Lain');
    SavingType::create(['cooperative_id' => $otherCooperative->id, 'name' => 'Simpanan Pokok', 'code' => 'POKOK-LAIN', 'minimum_amount' => 10000, 'is_active' => true]);

    expect(onboardingFlowFor($this->user, $otherCooperative)->step('jenis-simpanan')->isCompleted())->toBeTrue()
        ->and(onboardingFlowFor($this->user, $this->cooperative)->step('jenis-simpanan')->isCompleted())->toBeFalse();

    expect(OnboardingStepProgress::query()->where('scope_id', (string) $otherCooperative->id)->exists())->toBeTrue()
        ->and(OnboardingStepProgress::query()->where('scope_id', (string) $this->cooperative->id)->exists())->toBeFalse();
});

it('mengarahkan tombol langkah ke halaman panel koperasi yang benar', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative);

    $flow = onboardingFlowFor($this->user, $this->cooperative);

    expect($flow->step('jenis-simpanan')->url())
        ->toBe(route('filament.koperasi.configuration.resources.saving-types.index', ['tenant' => $this->cooperative->slug]));
});

it('memberi setiap tahap panduan selektor yang bisa disorot', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative);

    $stops = onboardingFlowFor($this->user, $this->cooperative)->step('kenali-kode-akun')->tour();

    expect($stops)->toHaveCount(2)
        ->and(array_column($stops, 'selector'))->each->not->toBeEmpty()
        ->and(array_column($stops, 'url'))->each->toBe(
            route('filament.koperasi.configuration.resources.chart-of-accounts.index', ['tenant' => $this->cooperative->slug]),
        );
});

it('mendaftarkan halaman persiapan berslug bahasa Inggris di kedua panel pengelola koperasi', function (string $panelId): void {
    expect(Route::has("filament.{$panelId}.pages.getting-started"))->toBeTrue()
        ->and(Route::getRoutes()->getByName("filament.{$panelId}.pages.getting-started")->uri())
        ->toBe("{$panelId}/{tenant}/getting-started");
})->with(['admin', 'koperasi']);

/**
 * Label menu tanpa grup di panel koperasi, berurutan seperti di sidebar.
 *
 * @return array<int, string>
 */
function ungroupedMenuLabels(User $user, Cooperative $cooperative): array
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);

    return collect(Filament::getNavigation())
        ->filter(fn ($group): bool => blank($group->getLabel()))
        ->flatMap(fn ($group) => $group->getItems())
        ->map(fn ($item): string => $item->getLabel())
        ->values()
        ->all();
}

it('menaruh menu persiapan tepat di bawah dashboard selama masih ada panduan', function (): void {
    $labels = ungroupedMenuLabels($this->user, $this->cooperative);

    expect(array_slice($labels, 0, 2))->toBe(['Dashboard', 'Persiapan Koperasi']);
});

it('menyembunyikan menu persiapan setelah semua panduan disembunyikan pengguna', function (): void {
    $onboarding = Onboarding::for($this->user, $this->cooperative);

    foreach ($onboarding->flows('koperasi') as $flow) {
        $onboarding->dismiss($flow->key());
    }

    expect(ungroupedMenuLabels($this->user, $this->cooperative))
        ->toContain('Dashboard')
        ->not->toContain('Persiapan Koperasi');
});

it('mendaftarkan pengelolaan panduan hanya di panel ops', function (): void {
    expect(Route::has('filament.ops.resources.onboarding-flows.index'))->toBeTrue()
        ->and(Route::has('filament.superadmin.resources.onboarding-flows.index'))->toBeFalse()
        ->and(Route::has('filament.koperasi.resources.onboarding-flows.index'))->toBeFalse()
        ->and(Route::has('filament.admin.resources.onboarding-flows.index'))->toBeFalse();
});
