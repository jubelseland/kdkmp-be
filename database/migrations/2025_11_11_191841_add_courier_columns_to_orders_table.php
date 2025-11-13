<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('courier_id')
                ->nullable()
                ->after('member_id')
                ->constrained('couriers')
                ->nullOnDelete();
            $table->string('tracking_number', 50)
                ->nullable()
                ->after('order_number')
                ->unique();
            $table->timestamp('courier_assigned_at')
                ->nullable()
                ->after('delivery_date');
            $table->text('courier_notes')
                ->nullable()
                ->after('courier_assigned_at');

            $table->index(['courier_id', 'tracking_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['courier_id']);
            $table->dropIndex('orders_courier_id_tracking_number_index');
            $table->dropUnique('orders_tracking_number_unique');

            $table->dropColumn([
                'courier_notes',
                'courier_assigned_at',
                'tracking_number',
                'courier_id',
            ]);
        });
    }
};
