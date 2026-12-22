<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetFileService;
use App\Services\CooperativeReset\CooperativeResetService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['backup.backup.destination.disks' => ['backups-s3']]);
    Storage::fake('backups-s3');
    Storage::fake('s3');
    Storage::fake('s3-proxy');

    $this->cooperative = fn (array $values = []): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-berkas-'.uniqid(),
        'name' => 'Koperasi Berkas',
        'type' => CooperativeType::Umum,
        'status' => 'active',
        ...$values,
    ]);

    $this->member = fn (Cooperative $cooperative, ?string $photo): int => DB::table('members')->insertGetId([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota',
        'member_number' => 'M-'.uniqid(),
        'profile_photo' => $photo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('menyalin lalu menghapus berkas koperasi sasaran saja', function (): void {
    $target = ($this->cooperative)(['logo' => 'logos/koperasi.png']);
    ($this->member)($target, 'members/foto-sasaran.jpg');
    ($this->member)(($this->cooperative)(), 'members/foto-lain.jpg');
    ($this->member)($target, 'logos/koperasi.png');

    foreach (['members/foto-sasaran.jpg', 'members/foto-lain.jpg', 'logos/koperasi.png'] as $path) {
        Storage::disk('s3')->put($path, $path);
    }

    $result = app(CooperativeResetService::class)->reset($target, User::factory()->ops()->create());

    expect($result->deletedFiles)->toBe(1)
        ->and($result->failedFiles)->toBe(0);

    Storage::disk('s3')->assertMissing('members/foto-sasaran.jpg');
    Storage::disk('s3')->assertExists('members/foto-lain.jpg');
    // Masih dipakai profil koperasi yang dipertahankan.
    Storage::disk('s3')->assertExists('logos/koperasi.png');

    $copies = str_replace('.zip', '-files', $result->path);
    Storage::disk('backups-s3')->assertExists("{$copies}/members/foto-sasaran.jpg");
});

it('mengenal setiap kolom berkas di database', function (): void {
    // Kolom yang namanya mirip tetapi tidak menyimpan berkas unggahan.
    $ignored = [
        'exports.file_disk', 'exports.file_name', 'imports.file_name', 'imports.file_path',
        'onboarding_flows.icon', 'onboarding_steps.icon',
        'cooperative_monitoring_finding_submissions.file_names',
    ];
    $unknown = [];

    foreach (collect(Schema::getTables(schema: DB::getDatabaseName()))->pluck('name') as $table) {
        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];

            if (preg_match('/(^|_)(photo|image|images|logo|file|proof|ktp|icon|path|paths|avatar_url)($|_)/', $name) === 1
                && in_array($column['type_name'], ['varchar', 'json', 'text'], true)
                && ! in_array($name, CooperativeResetFileService::FILE_COLUMNS[$table] ?? [], true)
                && ! in_array("{$table}.{$name}", $ignored, true)) {
                $unknown[] = "{$table}.{$name}";
            }
        }
    }

    expect($unknown)->toBe([]);
});
