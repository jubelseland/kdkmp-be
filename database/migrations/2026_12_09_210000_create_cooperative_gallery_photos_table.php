<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperative_gallery_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cooperative_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('caption')->nullable();
            $table->string('image_path'); // path relatif ke public/ (assets/...) atau disk media
            $table->date('taken_on')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['cooperative_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_gallery_photos');
    }
};
