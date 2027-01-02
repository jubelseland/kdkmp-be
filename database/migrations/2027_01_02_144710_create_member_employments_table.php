<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_employments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index()->comment('asn, pppk, atau non_asn');
            $table->string('nip', 30)->nullable()->index();
            $table->string('grade', 10)->nullable()->comment('Golongan');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_employments');
    }
};
