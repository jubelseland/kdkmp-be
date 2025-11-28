<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Drop foreign key constraint terlebih dahulu sebelum drop kolom (jika ada)
        // Gunakan raw SQL untuk menghindari error jika foreign key tidak ada
        if (Schema::hasColumn('shu_allocation_items', 'chart_of_account_id')) {
            try {
                $foreignKeys = DB::select("
                    SELECT CONSTRAINT_NAME 
                    FROM information_schema.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = DATABASE() 
                    AND TABLE_NAME = 'shu_allocation_items' 
                    AND COLUMN_NAME = 'chart_of_account_id'
                    AND REFERENCED_TABLE_NAME IS NOT NULL
                ");

                foreach ($foreignKeys as $fk) {
                    DB::statement("ALTER TABLE `shu_allocation_items` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
            } catch (\Exception $e) {
                // Foreign key mungkin sudah tidak ada, lanjutkan
            }
        }

        // Drop index allocation_type jika ada
        if (Schema::hasColumn('shu_allocation_items', 'allocation_type')) {
            try {
                $indexes = DB::select("
                    SELECT INDEX_NAME 
                    FROM information_schema.STATISTICS 
                    WHERE TABLE_SCHEMA = DATABASE() 
                    AND TABLE_NAME = 'shu_allocation_items' 
                    AND COLUMN_NAME = 'allocation_type'
                    AND INDEX_NAME != 'PRIMARY'
                ");

                foreach ($indexes as $idx) {
                    DB::statement("ALTER TABLE `shu_allocation_items` DROP INDEX `{$idx->INDEX_NAME}`");
                }
            } catch (\Exception $e) {
                // Index mungkin sudah tidak ada, lanjutkan
            }
        }

        Schema::table('shu_allocation_items', function (Blueprint $table) {

            // Hapus kolom yang tidak perlu (karena sekarang reference ke master)
            // Note: is_active tetap dipertahankan karena digunakan untuk menonaktifkan kategori opsional per koperasi
            $columnsToDrop = [];
            if (Schema::hasColumn('shu_allocation_items', 'name')) {
                $columnsToDrop[] = 'name';
            }
            if (Schema::hasColumn('shu_allocation_items', 'code')) {
                $columnsToDrop[] = 'code';
            }
            if (Schema::hasColumn('shu_allocation_items', 'allocation_type')) {
                $columnsToDrop[] = 'allocation_type';
            }
            if (Schema::hasColumn('shu_allocation_items', 'chart_of_account_id')) {
                $columnsToDrop[] = 'chart_of_account_id';
            }

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }

            // Tambah foreign key ke shu_allocation_types (jika belum ada)
            if (!Schema::hasColumn('shu_allocation_items', 'shu_allocation_type_id')) {
                // Tambahkan kolom nullable dulu
                $table->foreignId('shu_allocation_type_id')->nullable()->after('shu_allocation_setting_id');
                $table->index('shu_allocation_type_id');
            }
        });

        // Pastikan kolom shu_allocation_type_id nullable (jika sudah ada)
        if (Schema::hasColumn('shu_allocation_items', 'shu_allocation_type_id')) {
            // Drop foreign key constraint dulu jika ada
            try {
                $foreignKeys = DB::select("
                    SELECT CONSTRAINT_NAME 
                    FROM information_schema.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = DATABASE() 
                    AND TABLE_NAME = 'shu_allocation_items' 
                    AND COLUMN_NAME = 'shu_allocation_type_id'
                    AND REFERENCED_TABLE_NAME IS NOT NULL
                ");

                foreach ($foreignKeys as $fk) {
                    DB::statement("ALTER TABLE `shu_allocation_items` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
            } catch (\Exception $e) {
                // Foreign key mungkin sudah tidak ada, lanjutkan
            }

            // Ubah kolom menjadi nullable
            try {
                DB::statement('ALTER TABLE `shu_allocation_items` MODIFY COLUMN `shu_allocation_type_id` BIGINT UNSIGNED NULL');
            } catch (\Exception $e) {
                // Kolom mungkin sudah nullable, lanjutkan
            }
        }

        // Set NULL untuk data yang tidak valid sebelum menambahkan foreign key constraint
        // Hanya jika ada data di tabel shu_allocation_items
        if (Schema::hasTable('shu_allocation_items') && Schema::hasTable('shu_allocation_types')) {
            $validIds = DB::table('shu_allocation_types')->pluck('id')->toArray();
            if (!empty($validIds)) {
                // Update data yang tidak valid menjadi NULL
                DB::table('shu_allocation_items')
                    ->whereNotNull('shu_allocation_type_id')
                    ->whereNotIn('shu_allocation_type_id', $validIds)
                    ->update(['shu_allocation_type_id' => null]);
            } else {
                // Jika tabel shu_allocation_types kosong, set semua ke NULL
                DB::table('shu_allocation_items')
                    ->whereNotNull('shu_allocation_type_id')
                    ->update(['shu_allocation_type_id' => null]);
            }
        }

        // Tambahkan foreign key constraint setelah data dibersihkan
        if (Schema::hasColumn('shu_allocation_items', 'shu_allocation_type_id')) {
            // Drop constraint jika sudah ada (untuk re-run migration)
            try {
                $foreignKeys = DB::select("
                    SELECT CONSTRAINT_NAME 
                    FROM information_schema.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = DATABASE() 
                    AND TABLE_NAME = 'shu_allocation_items' 
                    AND COLUMN_NAME = 'shu_allocation_type_id'
                    AND REFERENCED_TABLE_NAME IS NOT NULL
                ");

                foreach ($foreignKeys as $fk) {
                    DB::statement("ALTER TABLE `shu_allocation_items` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
            } catch (\Exception $e) {
                // Foreign key mungkin belum ada, lanjutkan
            }

            // Tambahkan foreign key constraint
            Schema::table('shu_allocation_items', function (Blueprint $table) {
                $table->foreign('shu_allocation_type_id')
                    ->references('id')
                    ->on('shu_allocation_types')
                    ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        try {
            Schema::table('shu_allocation_items', function (Blueprint $table) {
                // Drop foreign key jika ada
                $table->dropForeign(['shu_allocation_type_id']);
                $table->dropIndex(['shu_allocation_type_id']);
                $table->dropColumn('shu_allocation_type_id');
            });
        } catch (\Exception $e) {
            // Foreign key mungkin sudah tidak ada, lanjutkan
        }

        // Restore kolom yang dihapus (hanya jika belum ada)
        if (!Schema::hasColumn('shu_allocation_items', 'name')) {
            try {
                Schema::table('shu_allocation_items', function (Blueprint $table) {
                    $table->string('name')->after('shu_allocation_setting_id');
                });
            } catch (\Exception $e) {
                // Kolom mungkin sudah ada
            }
        }

        if (!Schema::hasColumn('shu_allocation_items', 'code')) {
            try {
                Schema::table('shu_allocation_items', function (Blueprint $table) {
                    $table->string('code')->nullable()->after('name');
                });
            } catch (\Exception $e) {
                // Kolom mungkin sudah ada
            }
        }

        if (!Schema::hasColumn('shu_allocation_items', 'allocation_type')) {
            try {
                Schema::table('shu_allocation_items', function (Blueprint $table) {
                    $table->enum('allocation_type', ['wajib', 'opsional'])->default('wajib')->after('code');
                });
            } catch (\Exception $e) {
                // Kolom mungkin sudah ada
            }
        }

        if (!Schema::hasColumn('shu_allocation_items', 'chart_of_account_id')) {
            try {
                Schema::table('shu_allocation_items', function (Blueprint $table) {
                    $table->foreignId('chart_of_account_id')->nullable()->after('allocation_type')->constrained('chart_of_accounts')->nullOnDelete();
                });
            } catch (\Exception $e) {
                // Kolom mungkin sudah ada
            }
        }

        // Restore index
        try {
            Schema::table('shu_allocation_items', function (Blueprint $table) {
                $table->index('allocation_type');
            });
        } catch (\Exception $e) {
            // Index mungkin sudah ada
        }
    }
};
