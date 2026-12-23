<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-01 00:30:00');

    $this->cooperative = fn (string $status = 'active'): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-tagihan-'.uniqid(),
        'name' => 'Koperasi Tagihan '.uniqid(),
        'type' => CooperativeType::KDKMP,
        'status' => $status,
    ]);

    $this->type = fn (Cooperative $cooperative, bool $auto): SavingType => SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => $auto ? 'Simpanan Wajib' : 'Simpanan Sukarela',
        'code' => 'T'.uniqid(),
        'minimum_amount' => 20_000,
        'is_active' => true,
        'is_auto_generate_monthly' => $auto,
    ]);

    $this->member = function (Cooperative $cooperative, SavingType ...$types): Member {
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => 'Anggota '.uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        foreach ($types as $type) {
            SavingAccount::updateOrCreate(
                ['member_id' => $member->id, 'saving_type_id' => $type->id],
                ['cooperative_id' => $cooperative->id, 'account_number' => 'SA-'.uniqid(), 'balance' => 0, 'total_deposits' => 0, 'total_withdrawals' => 0],
            );
        }

        return $member;
    };

    $this->run = fn () => $this->artisan('saving:generate-obligations')->assertSuccessful()->run();
});

it('membuat dan merilis tagihan bulan berjalan hanya untuk jenis yang saklarnya aktif', function (): void {
    $cooperative = ($this->cooperative)();
    $auto = ($this->type)($cooperative, true);
    $manual = ($this->type)($cooperative, false);
    $member = ($this->member)($cooperative, $auto, $manual);
    // Draf tagihan manual milik pengurus tidak boleh ikut terkirim.
    $draft = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $manual->id,
        'period_year' => 2026,
        'period_month' => 3,
        'obligated_amount' => 5_000,
        'paid_amount' => 0,
        'remaining_amount' => 5_000,
        'status' => 'pending',
        'is_release' => false,
    ]);

    ($this->run)();
    ($this->run)();

    $generated = SavingObligation::where('saving_type_id', $auto->id)->sole();

    expect($generated->period_month)->toBe(3)
        ->and((float) $generated->obligated_amount)->toBe(20_000.0)
        ->and((bool) $generated->is_release)->toBeTrue()
        ->and((bool) $draft->fresh()->is_release)->toBeFalse();
});

it('melewati koperasi nonaktif dan tetap memproses koperasi lain bila satu gagal', function (): void {
    $inactive = ($this->cooperative)('inactive');
    ($this->member)($inactive, ($this->type)($inactive, true));
    // Belum punya anggota aktif.
    ($this->type)(($this->cooperative)(), true);
    $healthy = ($this->cooperative)();
    ($this->member)($healthy, ($this->type)($healthy, true));

    ($this->run)();

    expect(SavingObligation::pluck('cooperative_id')->all())->toBe([$healthy->id]);
});

it('dijadwalkan tiap tanggal satu', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'saving:generate-obligations'));

    expect($event?->expression)->toBe('30 0 1 * *');
});
