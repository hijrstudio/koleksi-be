<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Infografis multi-gambar: "image" tetap gambar utama (sampul & slide pertama), "gallery" = path gambar tambahan
 * berurutan. Data lama tidak perlu diubah (gallery null = satu gambar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guide_infographics', function (Blueprint $table) {
            $table->json('gallery')->nullable()->after('image');
        });
    }

    public function down(): void
    {
        Schema::table('guide_infographics', function (Blueprint $table) {
            $table->dropColumn('gallery');
        });
    }
};
