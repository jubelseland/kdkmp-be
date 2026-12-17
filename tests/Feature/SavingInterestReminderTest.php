<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingInterestRun;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-01 08:00:00');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ingat-jasa-'.uniqid(),
        'name' => 'Koperasi Ingat Jasa',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 0,
        'is_active' => true,
        'interest_rate' => 12,
    ]);

    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Satu',
        'member_number' => 'M-'.uniqid(),
        'membership_status' => 'active',
        'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $this->type->id],
        [
            'cooperative_id' => $this->cooperative->id,
            'account_number' => 'SA-'.uniqid(),
            'balance' => 1_000_000,
            'total_deposits' => 1_000_000,
            'total_withdrawals' => 0,
        ],
    );

    $this->admin = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    setPermissionsTeamId($this->cooperative->id);
    $this->admin->givePermissionTo(Permission::findOrCreate('receive_admin_notifications'));
    // Perintah terjadwal berjalan tanpa konteks koperasi.
    setPermissionsTeamId(null);

    $this->remind = fn () => $this->artisan('saving:remind-interest')->assertSuccessful()->run();
    $this->reminders = fn () => $this->admin->notifications()->get()
        ->filter(fn ($notification): bool => $notification->data['title'] === 'Jasa simpanan belum diproses');
});

it('mengingatkan pengurus bila jasa bulan lalu belum diproses', function (): void {
    ($this->remind)();

    expect(($this->reminders)())->toHaveCount(1)
        ->and(($this->reminders)()->first()->data['body'])->toContain('Februari 2026');
});

it('diam bila bulan lalu sudah diproses', function (): void {
    SavingInterestRun::create([
        'cooperative_id' => $this->cooperative->id,
        'period' => '2026-02-01',
        'total_gross' => 10_000,
        'total_tax' => 0,
        'total_net' => 10_000,
        'details' => ['rows' => [], 'members' => []],
    ]);

    ($this->remind)();

    expect(($this->reminders)())->toHaveCount(0);
});

it('diam bila koperasi tidak memberi jasa simpanan', function (): void {
    $this->type->update(['interest_rate' => 0]);

    ($this->remind)();

    expect(($this->reminders)())->toHaveCount(0);
});

it('dijadwalkan tiap tanggal satu', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'saving:remind-interest'));

    expect($event?->expression)->toBe('0 8 1 * *');
});
