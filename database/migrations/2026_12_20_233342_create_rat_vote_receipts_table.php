<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bukti anggota sudah memberikan suara pada suatu mata acara. Pilihan suara sengaja tidak disimpan
     * di sini agar suara bersifat rahasia; hanya jumlahnya yang dihitung di mata acara.
     */
    public function up(): void
    {
        Schema::create('rat_vote_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rat_agenda_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rat_meeting_attendee_id')->constrained()->cascadeOnDelete();
            $table->timestamp('voted_at');

            $table->unique(['rat_agenda_item_id', 'rat_meeting_attendee_id'], 'rat_vote_receipts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rat_vote_receipts');
    }
};
