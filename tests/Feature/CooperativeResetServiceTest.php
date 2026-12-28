<?php

use App\Data\CooperativeResetExport;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetExportService;
use App\Services\CooperativeReset\CooperativeResetPlan;
use App\Services\CooperativeReset\CooperativeResetService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CooperativeDataSeeder;

beforeEach(function (): void {
    config(['backup.backup.destination.disks' => ['backups-s3']]);
    Storage::fake('backups-s3');
    Storage::fake('s3');
    Storage::fake('s3-proxy');

    $this->cooperative = fn (): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-mesin-'.Str::random(8),
        'name' => 'Koperasi Mesin',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->actor = User::factory()->ops()->create();
});

/**
 * @return array<string, int>
 */
function resetTableCounts(): array
{
    return collect(Schema::getTables(schema: DB::getDatabaseName()))
        ->pluck('name')
        ->reject(fn (string $table): bool => $table === 'activity_log')
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
        ->all();
}

it('menghapus semua data koperasi sasaran tanpa menyentuh yang lain', function (): void {
    $target = ($this->cooperative)();
    $other = ($this->cooperative)();

    (new CooperativeDataSeeder($target))->seed();
    (new CooperativeDataSeeder($other))->seed();

    $planned = [];

    foreach ((new CooperativeResetPlan($target))->steps() as $table => $step) {
        $planned[$table] = $step['query']()->count();
    }

    // Setiap tabel di rencana harus punya contoh data, supaya tidak ada langkah yang lolos tanpa diuji.
    expect(array_keys(array_filter($planned, fn (int $total): bool => $total === 0)))->toBe([]);

    $before = resetTableCounts();

    app(CooperativeResetService::class)->reset($target, $this->actor);

    $expected = $before;

    foreach ($planned as $table => $total) {
        $expected[$table] -= $total;
    }

    expect(resetTableCounts())->toBe($expected)
        ->and(Cooperative::find($target->id))->not->toBeNull()
        ->and(DB::table('activity_log')->where('description', 'Reset data koperasi')->count())->toBe(1);
});

it('melepas alamat milik akun yang dipertahankan dan tidak menghapus akunnya', function (): void {
    $target = ($this->cooperative)();
    $seeder = new CooperativeDataSeeder($target);
    $seeder->seed();

    DB::table('users')->where('id', $seeder->memberUser->id)->update(['cooperative_id' => ($this->cooperative)()->id]);

    app(CooperativeResetService::class)->reset($target, $this->actor);

    expect(User::find($seeder->memberUser->id))->not->toBeNull()
        ->and(DB::table('member_addresses')->where('user_id', $seeder->memberUser->id)->value('member_id'))->toBeNull()
        ->and(DB::table('member_addresses')->where('user_id', $seeder->memberUser->id)->count())->toBe(1);
});

it('tidak menghapus apa pun jika ekspor gagal', function (): void {
    $target = ($this->cooperative)();
    (new CooperativeDataSeeder($target))->seed();
    $before = resetTableCounts();

    $this->mock(CooperativeResetExportService::class)
        ->shouldReceive('export')->andThrow(new RuntimeException('Ekspor gagal disimpan'));

    expect(fn () => app(CooperativeResetService::class)->reset($target, $this->actor))
        ->toThrow(RuntimeException::class, 'Ekspor gagal disimpan')
        ->and(resetTableCounts())->toBe($before);
});

it('menghapus transaksi kasir dan hak penitip yang merujuk tabelnya sendiri', function (): void {
    $target = ($this->cooperative)();
    (new CooperativeDataSeeder($target))->seed();

    foreach (['consignment_entries' => 'reversal_of_id', 'pos_transactions' => 'replaces_transaction_id'] as $table => $column) {
        DB::table($table)->where('cooperative_id', $target->id)->update([$column => DB::raw('id')]);
    }

    app(CooperativeResetService::class)->reset($target, $this->actor);

    expect(DB::table('consignment_entries')->where('cooperative_id', $target->id)->count())->toBe(0)
        ->and(DB::table('pos_transactions')->where('cooperative_id', $target->id)->count())->toBe(0);
});

it('membatalkan seluruh reset jika ada data yang tidak ikut terekspor', function (): void {
    $target = ($this->cooperative)();
    (new CooperativeDataSeeder($target))->seed();
    $before = resetTableCounts();

    $export = $this->mock(CooperativeResetExportService::class);
    $export->shouldReceive('includes')->andReturnUsing(fn (string $table): bool => $table === 'members');
    $export->shouldReceive('export')->andReturn(new CooperativeResetExport('backups-s3', 'x.zip', []));

    expect(fn () => app(CooperativeResetService::class)->reset($target, $this->actor))
        ->toThrow(RuntimeException::class, 'bertambah saat reset berjalan')
        ->and(resetTableCounts())->toBe($before);
});

it('menolak reset jika ada pembayaran gateway yang berhasil', function (): void {
    $target = ($this->cooperative)();
    (new CooperativeDataSeeder($target))->seed();
    DB::table('payment_gateway_sessions')->where('cooperative_id', $target->id)->update(['status' => 'paid']);
    $before = resetTableCounts();

    expect(fn () => app(CooperativeResetService::class)->reset($target, $this->actor))
        ->toThrow(RuntimeException::class, 'sudah berhasil')
        ->and(resetTableCounts())->toBe($before)
        ->and(Storage::disk('backups-s3')->allFiles())->toBe([]);
});
