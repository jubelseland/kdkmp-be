<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetPlan;
use App\Services\CooperativeReset\CooperativeResetPreviewService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function resetCooperative(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-reset-'.uniqid(),
        'name' => 'Koperasi Reset',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
}

function resetRow(string $table, array $values): int
{
    return DB::table($table)->insertGetId([...$values, 'created_at' => now(), 'updated_at' => now()]);
}

function resetMember(Cooperative $cooperative, ?User $user = null, array $values = []): int
{
    return resetRow('members', [
        'cooperative_id' => $cooperative->id,
        'user_id' => $user?->id,
        'full_name' => 'Anggota',
        'member_number' => 'M-'.uniqid(),
        ...$values,
    ]);
}

function resetAccount(Cooperative $cooperative): User
{
    return User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);
}

function resetGatewaySession(Cooperative $cooperative, string $status): void
{
    $paymentMethodId = resetRow('payment_methods', [
        'cooperative_id' => $cooperative->id,
        'name' => 'VA',
        'type' => 'cash',
    ]);

    DB::table('payment_gateway_sessions')->insert([
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => $paymentMethodId,
        'member_id' => resetMember($cooperative),
        'provider' => 'btn',
        'channel' => 'va',
        'payable_type' => 'order',
        'payable_id' => 1,
        'amount' => 10000,
        'status' => $status,
        'idempotency_key' => uniqid(),
        'external_order_id' => uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('menggolongkan setiap tabel sebagai dihapus atau dipertahankan', function (): void {
    $tables = collect(Schema::getTables(schema: DB::getDatabaseName()))->pluck('name');
    $deleted = collect(array_keys((new CooperativeResetPlan(resetCooperative()))->steps()));

    expect($tables->diff($deleted)->diff(CooperativeResetPlan::KEPT_TABLES)->values()->all())->toBe([])
        ->and($deleted->intersect(CooperativeResetPlan::KEPT_TABLES)->values()->all())->toBe([])
        ->and($deleted->diff($tables)->values()->all())->toBe([]);
});

it('menghapus tabel anak sebelum induknya', function (): void {
    $order = array_flip(array_keys((new CooperativeResetPlan(resetCooperative()))->steps()));
    $violations = [];

    foreach (array_keys($order) as $table) {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $parent = $foreignKey['foreign_table'];

            if ($parent === $table || ! isset($order[$parent]) || $foreignKey['on_delete'] === 'set null') {
                continue;
            }

            if ($order[$table] > $order[$parent]) {
                $violations[] = "{$table} harus sebelum {$parent}";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('hanya menghitung data koperasi yang dipilih tanpa mengubah apa pun', function (): void {
    $target = resetCooperative();
    $other = resetCooperative();

    resetMember($target, resetAccount($target));
    resetMember($target, values: ['deleted_at' => now()]);
    resetMember($other, resetAccount($other));
    resetRow('saving_types', ['cooperative_id' => $other->id, 'name' => 'Pokok', 'code' => 'P', 'minimum_amount' => 0]);

    $preview = app(CooperativeResetPreviewService::class)->preview($target);

    expect($preview->counts)->toBe([
        'Anggota' => ['members' => 2],
        'Akun login anggota' => ['users' => 1],
    ])
        ->and($preview->total())->toBe(3)
        ->and($preview->isAllowed())->toBeTrue()
        ->and(DB::table('members')->count())->toBe(3)
        ->and(User::count())->toBe(2);
});

it('mempertahankan akun anggota yang juga petugas atau milik koperasi lain', function (): void {
    $target = resetCooperative();

    $plain = resetAccount($target);
    $approver = resetAccount($target);
    $foreign = resetAccount(resetCooperative());

    resetAccount($target)->forceFill(['approved_by' => $approver->id])->save();
    resetMember($target, $plain);
    resetMember($target, $approver);
    resetMember($target, $foreign);

    $plan = new CooperativeResetPlan($target);

    expect($plan->memberOnlyUserIds())->toBe([$plain->id])
        ->and($plan->keptMemberAccountCount())->toBe(2)
        ->and(app(CooperativeResetPreviewService::class)->preview($target)->warnings)->toHaveCount(1);
});

it('menolak reset jika ada pembayaran gateway', function (string $status): void {
    $cooperative = resetCooperative();
    resetGatewaySession($cooperative, $status);

    $preview = app(CooperativeResetPreviewService::class)->preview($cooperative);

    expect($preview->isAllowed())->toBeFalse()
        ->and($preview->blockers)->toHaveCount(1);
})->with(['paid', 'pending', 'initiating']);

it('mengizinkan reset jika pembayaran gateway sudah gagal', function (): void {
    $cooperative = resetCooperative();
    resetGatewaySession($cooperative, 'failed');

    expect(app(CooperativeResetPreviewService::class)->preview($cooperative)->isAllowed())->toBeTrue();
});

it('menampilkan hasil hitung lewat perintah artisan', function (): void {
    $cooperative = resetCooperative();
    resetMember($cooperative);

    $this->artisan('cooperative:reset-preview', ['cooperative' => $cooperative->slug])
        ->expectsOutputToContain('1 baris akan terhapus')
        ->assertSuccessful();
});

it('tidak membiarkan database menghapus baris di luar rencana', function (): void {
    $steps = (new CooperativeResetPlan(resetCooperative()))->steps();
    $unplanned = [];

    foreach (collect(Schema::getTables(schema: DB::getDatabaseName()))->pluck('name')->diff(array_keys($steps)) as $table) {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $guarded = $foreignKey['foreign_table'] === 'users'
                && array_intersect($foreignKey['columns'], CooperativeResetPlan::STAFF_FOOTPRINTS[$table] ?? []) !== [];

            if ($foreignKey['on_delete'] === 'cascade' && isset($steps[$foreignKey['foreign_table']]) && ! $guarded) {
                $unplanned[] = "{$table} ikut terhapus lewat {$foreignKey['foreign_table']}";
            }
        }
    }

    expect($unplanned)->toBe([]);
});
