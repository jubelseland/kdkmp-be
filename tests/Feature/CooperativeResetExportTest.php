<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetExportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['backup.backup.destination.disks' => ['backups-s3']]);
    Storage::fake('backups-s3');

    $this->cooperative = fn (): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ekspor-'.uniqid(),
        'name' => 'Koperasi Ekspor',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->member = fn (Cooperative $cooperative, string $name, ?User $user = null): int => DB::table('members')->insertGetId([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user?->id,
        'full_name' => $name,
        'member_number' => 'M-'.uniqid(),
        'deleted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('mengekspor hanya data koperasi yang dipilih tanpa menghapusnya', function (): void {
    $target = ($this->cooperative)();
    $user = User::factory()->create(['cooperative_id' => $target->id, 'affiliation' => Affiliation::Cooperative]);
    ($this->member)($target, 'Anggota Sasaran', $user);
    ($this->member)(($this->cooperative)(), 'Anggota Lain');

    DB::table('sessions')->insert(['id' => 'sesi-rahasia', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => 1]);

    $export = app(CooperativeResetExportService::class)->export($target);

    expect($export->rows)->toBe(['members' => 1, 'users' => 1])
        ->and($export->path)->toStartWith("cooperative-reset/{$target->id}/")->toEndWith('.zip');

    Storage::disk('backups-s3')->assertExists($export->path);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('backups-s3')->path($export->path));
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $member = json_decode(trim($zip->getFromName('data/members.jsonl')), true);

    expect($manifest['cooperative']['id'])->toBe($target->id)
        ->and($manifest['tables'])->toBe($export->rows)
        ->and($member['full_name'])->toBe('Anggota Sasaran')
        ->and($zip->locateName('data/sessions.jsonl'))->toBeFalse()
        ->and($zip->numFiles)->toBe(3)
        ->and(DB::table('members')->count())->toBe(2);

    $zip->close();
});

it('gagal dengan jelas jika berkas tidak tersimpan', function (): void {
    $disk = Mockery::mock();
    $disk->shouldReceive('put')->andReturnFalse();
    Storage::shouldReceive('disk')->andReturn($disk);

    app(CooperativeResetExportService::class)->export(($this->cooperative)());
})->throws(RuntimeException::class, 'Ekspor gagal disimpan');

it('mengekspor lewat perintah artisan', function (): void {
    $cooperative = ($this->cooperative)();
    ($this->member)($cooperative, 'Anggota');

    $this->artisan('cooperative:reset-preview', ['cooperative' => $cooperative->slug, '--export' => true])
        ->expectsOutputToContain('1 baris diekspor')
        ->assertSuccessful();

    expect(Storage::disk('backups-s3')->allFiles())->toHaveCount(1);
});
