<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('menghapus permanen koperasi yang masih punya transaksi POS', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-force-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'legal_number' => 'BH-'.uniqid(),
        'name' => 'Koperasi Force Delete',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
        'address' => 'Alamat',
    ]);

    $cashier = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $storeId = DB::table('stores')->insertGetId([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko',
        'slug' => 'toko',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $paymentMethodId = DB::table('payment_methods')->insertGetId([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('pos_transactions')->insert([
        'transaction_number' => 'POS-'.uniqid(),
        'store_id' => $storeId,
        'cooperative_id' => $cooperative->id,
        'cashier_id' => $cashier->id,
        'payment_method_id' => $paymentMethodId,
        'transaction_date' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cooperative->delete();
    $cooperative->forceDelete();

    expect(Cooperative::withTrashed()->find($cooperative->id))->toBeNull()
        ->and(DB::table('pos_transactions')->where('cooperative_id', $cooperative->id)->exists())->toBeFalse();
});
