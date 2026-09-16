<?php

use App\Enums\CooperativeType;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\CooperativeOfficial;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\User;
use App\Services\Pimpinan\SystemUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function shortNik(): string
{
    return (string) random_int(1000000000, 9999999999);
}

function makeUsageCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function linkOfficialAccount(Cooperative $cooperative, string $nik): void
{
    CooperativeOfficial::create([
        'cooperative_id' => $cooperative->id,
        'nik' => $nik,
        'name' => 'Pengurus',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => User::factory()->create(['cooperative_id' => $cooperative->id])->id,
        'nik' => $nik,
        'full_name' => 'Pengurus',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
    ]);
}

function recordJournal(Cooperative $cooperative, string $date): void
{
    JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => $date,
        'description' => 'Jurnal uji pemakaian sistem',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);
}

it('menandai belum_akun kalau tidak ada pengurus/pengawas yang tertaut akun', function (): void {
    $suffix = uniqid('', true);
    $cooperative = makeUsageCooperative('usage-belum-akun-'.$suffix);

    CooperativeOfficial::create([
        'cooperative_id' => $cooperative->id,
        'nik' => shortNik(),
        'name' => 'Pengurus Tanpa Akun',
        'position' => 'Ketua',
        'board_role' => 'PENGURUS',
    ]);

    $level = app(SystemUsageService::class)->levelFor($cooperative);

    expect($level)->toBe(SystemUsageLevel::BelumAkun);
});

it('menandai akun_belum_pakai kalau sudah tertaut akun tapi belum pernah jurnal', function (): void {
    $suffix = uniqid('', true);
    $cooperative = makeUsageCooperative('usage-belum-pakai-'.$suffix);

    linkOfficialAccount($cooperative, shortNik());

    $level = app(SystemUsageService::class)->levelFor($cooperative);

    expect($level)->toBe(SystemUsageLevel::AkunBelumPakai);
});

it('menandai pakai_sebagian kalau jurnal terakhir di luar 30 hari terakhir', function (): void {
    $suffix = uniqid('', true);
    $cooperative = makeUsageCooperative('usage-sebagian-'.$suffix);

    linkOfficialAccount($cooperative, shortNik());
    recordJournal($cooperative, now()->subDays(45)->toDateString());

    $level = app(SystemUsageService::class)->levelFor($cooperative);

    expect($level)->toBe(SystemUsageLevel::PakaiSebagian);
});

it('menandai pakai_aktif kalau ada jurnal dalam 30 hari terakhir', function (): void {
    $suffix = uniqid('', true);
    $cooperative = makeUsageCooperative('usage-aktif-'.$suffix);

    linkOfficialAccount($cooperative, shortNik());
    recordJournal($cooperative, now()->subDays(5)->toDateString());

    $level = app(SystemUsageService::class)->levelFor($cooperative);

    expect($level)->toBe(SystemUsageLevel::PakaiAktif);
});

it('tidak menghitung akun anggota biasa yang bukan pengurus/pengawas sebagai pemakaian', function (): void {
    $suffix = uniqid('', true);
    $cooperative = makeUsageCooperative('usage-anggota-biasa-'.$suffix);

    // Anggota biasa (bukan pengurus/pengawas) yang sudah punya akun — NIK tidak match ke cooperative_officials.
    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => User::factory()->create(['cooperative_id' => $cooperative->id])->id,
        'nik' => shortNik(),
        'full_name' => 'Anggota Biasa',
        'member_number' => 'MB-anggota-'.$suffix,
        'membership_status' => 'active',
    ]);

    $level = app(SystemUsageService::class)->levelFor($cooperative);

    expect($level)->toBe(SystemUsageLevel::BelumAkun);
});
