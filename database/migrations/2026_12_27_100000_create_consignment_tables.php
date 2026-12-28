<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konsinyasi tahap 1: barang titipan anggota dijual di kasir, hak penitip dicatat per penjualan, sisa barang
 * dihitung, lalu penitip dibayar. Produk titipan memakai tabel products yang sama dengan penanda, tetapi
 * stoknya hanya bergerak lewat dokumen titipan.
 *
 * Dokumen titipan dan buku hak penitip tidak punya soft delete: koreksi ditulis sebagai baris baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooperatives', function (Blueprint $table) {
            $table->boolean('consignment_enabled')->default(false)->after('withholds_saving_interest_tax');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_consignment')->default(false)->after('type');
            $table->foreignId('consignor_member_id')->nullable()->after('is_consignment')->constrained('members')->restrictOnDelete();
            // wet_food: makanan basah, packaged_food: makanan kemasan, farm: hasil tani, craft: kerajinan dan lainnya.
            $table->string('consignment_category', 20)->nullable()->after('consignor_member_id');
            $table->unsignedSmallInteger('expiry_alert_days')->default(7)->after('consignment_category');
            // Barang timbangan: stok dalam gram, harga per kilogram.
            $table->boolean('is_weighed')->default(false)->after('expiry_alert_days');
            $table->string('food_permit_number', 60)->nullable()->after('is_weighed');
            $table->string('halal_number', 60)->nullable()->after('food_permit_number');

            $table->index(['store_id', 'is_consignment', 'is_active'], 'products_store_consignment_idx');
        });

        // Riwayat skema dan harga: baris terbaru yang berlaku, baris lama tidak diubah.
        Schema::create('consignment_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // margin: harga dasar penitip, percent: komisi persen, nominal: komisi rupiah per barang.
            $table->string('scheme', 20);
            $table->decimal('value', 15, 2);
            $table->decimal('selling_price', 15, 2);
            $table->decimal('member_selling_price', 15, 2)->nullable();
            // Harga satuan lain dan harga bertingkat pada saat itu, untuk riwayat.
            $table->json('price_list')->nullable();
            $table->timestamp('effective_from')->useCurrent();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'effective_from', 'id']);
        });

        Schema::create('consignment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('receipt_number', 40);
            $table->timestamp('received_at')->useCurrent();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            // Salah input dibatalkan selama barangnya masih utuh; dokumennya tetap tersimpan.
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'receipt_number']);
            $table->unique(['cooperative_id', 'idempotency_key']);
            $table->index(['member_id', 'received_at']);
        });

        Schema::create('consignment_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consignment_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Dalam satuan dasar; gram untuk barang timbangan');
            $table->date('expires_on')->nullable();
            // Salinan kesepakatan saat dititipkan, untuk nota. Penjualan memakai kesepakatan terbaru.
            $table->string('scheme', 20);
            $table->decimal('scheme_value', 15, 2);
            $table->decimal('selling_price', 15, 2);
            $table->decimal('payable_per_unit', 15, 2)->comment('Hak penitip per satuan harga');
            $table->timestamps();

            $table->index(['product_id', 'expires_on']);
        });

        Schema::table('product_stock_layers', function (Blueprint $table) {
            $table->foreignId('consignment_receipt_item_id')->nullable()->after('inventory_item_id')->constrained()->restrictOnDelete();
        });

        Schema::create('consignment_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('count_number', 40);
            // period_end: akhir periode, payout: penitip mengambil uang lebih awal.
            $table->string('reason', 20);
            $table->timestamp('counted_at')->useCurrent();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'count_number']);
            $table->unique(['cooperative_id', 'idempotency_key']);
            $table->index(['member_id', 'counted_at']);
        });

        Schema::create('consignment_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consignment_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->integer('system_quantity')->comment('Catatan aplikasi saat dihitung; negatif bila penjualan offline melebihi stok');
            $table->unsignedInteger('shelf_quantity')->comment('Layak jual di rak');
            $table->unsignedInteger('expired_quantity')->default(0);
            $table->unsignedInteger('damaged_quantity')->default(0)->comment('Rusak wajar, ditanggung penitip');
            $table->unsignedInteger('store_damaged_quantity')->default(0)->comment('Rusak karena toko, diganti koperasi');
            $table->unsignedInteger('lost_quantity')->default(0)->comment('Hilang, diganti koperasi');
            $table->unsignedInteger('surplus_quantity')->default(0)->comment('Di rak lebih banyak dari catatan');
            $table->unsignedInteger('returned_quantity')->default(0)->comment('Kembali ke penitip saat hitungan ini');
            $table->integer('sold_quantity')->default(0)->comment('Terjual sejak hitungan sebelumnya');
            $table->decimal('sold_amount', 15, 2)->default(0)->comment('Hak penitip dari yang terjual');
            $table->decimal('compensation_amount', 15, 2)->default(0);
            $table->decimal('surplus_amount', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['consignment_count_id', 'product_id'], 'consignment_count_items_product_unique');
            $table->index(['product_id', 'consignment_count_id'], 'consignment_count_items_product_idx');
        });

        Schema::create('consignment_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('settlement_number', 40);
            $table->decimal('sold_amount', 15, 2)->default(0);
            $table->decimal('compensation_amount', 15, 2)->default(0);
            // Dikembalikan pembeli dan kelebihan di rak; disimpan sebagai angka positif.
            $table->decimal('deduction_amount', 15, 2)->default(0);
            $table->decimal('amount', 15, 2);
            // cash: tunai dari bendahara (bukan laci kasir), bank_transfer: transfer, saving_deposit: Simpanan Sukarela.
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->string('representative_name', 150)->nullable();
            $table->string('notes', 500)->nullable();
            // paid: sudah dibayar, cancelled: dibatalkan, haknya kembali belum dibayar.
            $table->string('status', 20)->default('paid');
            $table->json('lines')->nullable()->comment('Rincian per barang saat dibayar, untuk bukti');
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('saving_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->useCurrent();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'settlement_number']);
            $table->unique(['cooperative_id', 'idempotency_key']);
            $table->index(['member_id', 'status']);
            $table->index(['cooperative_id', 'paid_at']);
        });

        // Buku hak penitip. Jumlah dan nilainya tidak pernah diubah; pembatalan ditulis sebagai baris baru.
        Schema::create('consignment_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // sale: terjual, reversal: dikembalikan pembeli atau dibatalkan, compensation: hilang atau rusak karena
            // toko, surplus: kelebihan di rak.
            $table->string('kind', 20);
            $table->integer('quantity')->comment('Dalam satuan dasar; negatif = mengurangi');
            $table->decimal('gross_amount', 15, 2)->default(0)->comment('Uang pembeli setelah diskon');
            $table->decimal('amount', 15, 2)->comment('Hak penitip; negatif = mengurangi');
            $table->decimal('cooperative_share', 15, 2)->default(0)->comment('Bagian koperasi dari penjualan');
            $table->foreignId('consignment_receipt_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('pos_transaction_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('pos_transaction_detail_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reversal_of_id')->nullable()->constrained('consignment_entries')->restrictOnDelete();
            // Terisi setelah barangnya dihitung; hanya baris yang sudah dihitung yang boleh dibayar.
            $table->foreignId('count_id')->nullable()->constrained('consignment_counts')->restrictOnDelete();
            // Terisi setelah dibayar; kosong lagi bila pembayarannya dibatalkan.
            $table->foreignId('settlement_id')->nullable()->constrained('consignment_settlements')->restrictOnDelete();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['member_id', 'settlement_id', 'count_id']);
            $table->index(['product_id', 'count_id']);
            $table->index(['cooperative_id', 'settlement_id']);
        });

        // Retur Konsinyasi: barang yang dikembalikan ke penitip, dan apakah sudah diambil.
        Schema::create('consignment_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('count_id')->nullable()->constrained('consignment_counts')->restrictOnDelete();
            $table->string('return_number', 40);
            $table->unsignedInteger('quantity');
            // unsold: tidak laku sampai akhir periode, near_expiry: mendekati kedaluwarsa, expired: lewat tanggal,
            // requested: diminta kembali oleh penitip.
            $table->string('reason', 20);
            // waiting: menunggu diambil, picked_up: sudah diambil, discarded: dikeluarkan toko setelah batas ambil.
            $table->string('status', 20)->default('waiting');
            $table->timestamp('returned_at')->useCurrent();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('notified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('pickup_deadline')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'return_number']);
            $table->index(['cooperative_id', 'status']);
            $table->index(['member_id', 'status']);
        });

        Schema::table('pos_transactions', function (Blueprint $table) {
            // Retur sebagian: struk lama diretur utuh, barang yang tidak dikembalikan pindah ke struk pengganti.
            $table->foreignId('replaces_transaction_id')->nullable()->after('refund_shift_id')->constrained('pos_transactions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_transaction_id');
        });

        Schema::dropIfExists('consignment_returns');
        Schema::dropIfExists('consignment_entries');
        Schema::dropIfExists('consignment_settlements');
        Schema::dropIfExists('consignment_count_items');
        Schema::dropIfExists('consignment_counts');

        Schema::table('product_stock_layers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consignment_receipt_item_id');
        });

        Schema::dropIfExists('consignment_receipt_items');
        Schema::dropIfExists('consignment_receipts');
        Schema::dropIfExists('consignment_terms');

        Schema::table('products', function (Blueprint $table) {
            // MariaDB butuh indeks tunggal untuk FK store_id sebelum indeks gabungan ini dilepas.
            $table->dropIndex('products_store_consignment_idx');
            $table->dropConstrainedForeignId('consignor_member_id');
            $table->dropColumn(['is_consignment', 'consignment_category', 'expiry_alert_days', 'is_weighed', 'food_permit_number', 'halal_number']);
        });

        Schema::table('cooperatives', function (Blueprint $table) {
            $table->dropColumn('consignment_enabled');
        });
    }
};
