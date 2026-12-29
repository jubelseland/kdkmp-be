<?php

use Database\Seeders\ConsignmentPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penitip barang konsinyasi menjadi Supplier (perorangan atau badan usaha), tidak lagi harus anggota. Supplier yang
 * juga anggota ditautkan ke data anggotanya. Penitip lama disalin menjadi supplier beserta tautannya, lalu semua
 * dokumen titipan dipindah ke supplier itu; jumlah dan nilainya tidak berubah.
 */
return new class extends Migration
{
    /** Tabel dokumen titipan => kolom lain dalam indeks penitipnya. */
    private const DOCUMENTS = [
        'consignment_receipts' => ['received_at'],
        'consignment_counts' => ['counted_at'],
        'consignment_settlements' => ['status'],
        'consignment_entries' => ['settlement_id', 'count_id'],
        'consignment_returns' => ['status'],
    ];

    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            // individual: perorangan, business: badan usaha.
            $table->string('type', 20)->default('individual');
            $table->string('identity_number', 30)->nullable()->comment('No. KTP untuk perorangan, NIB untuk badan usaha');
            $table->string('name', 200);
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable()->comment('Email PIC, untuk badan usaha');
            // Terisi bila supplier ini juga anggota koperasi.
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['cooperative_id', 'identity_number']);
            $table->index(['cooperative_id', 'name']);
        });

        $this->copyConsignors();

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('is_consignment')->constrained()->restrictOnDelete();
        });
        DB::statement('UPDATE products JOIN suppliers ON suppliers.member_id = products.consignor_member_id SET products.supplier_id = suppliers.id');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consignor_member_id');
        });

        foreach (self::DOCUMENTS as $name => $indexed) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->unsignedBigInteger('supplier_id')->nullable()->after($name === 'consignment_settlements' || $name === 'consignment_entries' ? 'cooperative_id' : 'store_id');
            });
            DB::statement("UPDATE {$name} JOIN suppliers ON suppliers.member_id = {$name}.member_id SET {$name}.supplier_id = suppliers.id");
            Schema::table($name, function (Blueprint $table) use ($indexed) {
                $table->unsignedBigInteger('supplier_id')->nullable(false)->change();
                $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
                $table->index(['supplier_id', ...$indexed]);
                $table->dropForeign(['member_id']);
                $table->dropIndex(['member_id', ...$indexed]);
                $table->dropColumn('member_id');
            });
        }

        // Izinnya ikut dipasang di sini, supaya menunya muncul untuk pengurus tanpa langkah tambahan setelah deploy.
        // Hanya bila izinnya belum pernah ada, supaya izin yang sudah dicabut lewat menu Peran tidak kembali sendiri.
        if (DB::table('roles')->exists() && DB::table('permissions')->where('name', 'like', '%:Consignment')->doesntExist()) {
            (new ConsignmentPermissionSeeder)->run();
        }
    }

    public function down(): void
    {
        $strangers = DB::table('suppliers')->whereNull('member_id')->pluck('id');

        foreach (['products', ...array_keys(self::DOCUMENTS)] as $name) {
            if (DB::table($name)->whereIn('supplier_id', $strangers)->exists()) {
                throw new RuntimeException('Tidak bisa dikembalikan: sudah ada titipan dari supplier yang bukan anggota.');
            }
        }

        foreach (self::DOCUMENTS as $name => $indexed) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('member_id')->nullable()->after('supplier_id');
            });
            DB::statement("UPDATE {$name} JOIN suppliers ON suppliers.id = {$name}.supplier_id SET {$name}.member_id = suppliers.member_id");
            Schema::table($name, function (Blueprint $table) use ($indexed) {
                $table->unsignedBigInteger('member_id')->nullable(false)->change();
                $table->foreign('member_id')->references('id')->on('members')->restrictOnDelete();
                $table->index(['member_id', ...$indexed]);
                $table->dropForeign(['supplier_id']);
                $table->dropIndex(['supplier_id', ...$indexed]);
                $table->dropColumn('supplier_id');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('consignor_member_id')->nullable()->after('is_consignment')->constrained('members')->restrictOnDelete();
        });
        DB::statement('UPDATE products JOIN suppliers ON suppliers.id = products.supplier_id SET products.consignor_member_id = suppliers.member_id');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::dropIfExists('suppliers');
    }

    /** Satu supplier untuk setiap anggota yang pernah menitipkan barang. */
    private function copyConsignors(): void
    {
        $memberIds = DB::table('products')->whereNotNull('consignor_member_id')->select('consignor_member_id as member_id');

        foreach (array_keys(self::DOCUMENTS) as $name) {
            $memberIds->union(DB::table($name)->select('member_id'));
        }

        $used = [];

        foreach (DB::table('members')->whereIn('id', $memberIds->pluck('member_id'))->orderBy('id')->get() as $member) {
            $nik = trim((string) $member->nik);
            $key = "{$member->cooperative_id}:{$nik}";
            // NIK lama yang tidak lengkap atau kembar dikosongkan; pengurus melengkapinya saat mengubah supplier.
            $isUsable = preg_match('/^\d{16}$/', $nik) === 1 && ! isset($used[$key]);
            $used[$key] = true;

            DB::table('suppliers')->insert([
                'cooperative_id' => $member->cooperative_id,
                'type' => 'individual',
                'identity_number' => $isUsable ? $nik : null,
                'name' => mb_substr((string) $member->full_name, 0, 200),
                'phone' => $member->phone === null ? null : mb_substr($member->phone, 0, 30),
                'member_id' => $member->id,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
