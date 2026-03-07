<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
  public function up(): void
  {
    // Focus ONLY on orders table as requested
    $this->fixConstraint('orders', 'order_number', 'orders_order_number_unique', 'orders_coop_order_number_unique');
  }

  private function fixConstraint($table, $column, $globalIndexName, $compositeIndexName)
  {
    if (Schema::hasTable($table)) {
      Schema::table($table, function (Blueprint $table) use ($column, $globalIndexName, $compositeIndexName) {
        // 1. Drop Global Unique if exists
        $existsGlobal = $this->indexExists($table->getTable(), $globalIndexName);
        if ($existsGlobal) {
          $table->dropUnique($globalIndexName);
        }

        // 2. Add Composite Unique if NOT exists
        $existsComposite = $this->indexExists($table->getTable(), $compositeIndexName);
        if (!$existsComposite) {
          $table->unique(['cooperative_id', $column], $compositeIndexName);
        }
      });
    }
  }

  private function indexExists($table, $indexName)
  {
    $conn = Schema::getConnection();
    $dbName = $conn->getDatabaseName();
    $result = $conn->select("
            SELECT COUNT(1) as count 
            FROM INFORMATION_SCHEMA.STATISTICS 
            WHERE table_schema = ? 
            AND table_name = ? 
            AND index_name = ?
        ", [$dbName, $table, $indexName]);

    return ($result[0]->count ?? 0) > 0;
  }

  public function down(): void
  {
    // No revert logic
  }
};
