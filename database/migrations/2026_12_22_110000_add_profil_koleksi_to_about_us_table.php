<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tentang Kami: dokumen PDF "Profil KOLEKSI" (ID + versi Inggris opsional; kosong → halaman EN memakai versi ID).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('about_us', function (Blueprint $table) {
            $table->string('profil_koleksi')->nullable()->after('aturan_ad_art_en');
            $table->string('profil_koleksi_en')->nullable()->after('profil_koleksi');
        });
    }

    public function down(): void
    {
        Schema::table('about_us', function (Blueprint $table) {
            $table->dropColumn(['profil_koleksi', 'profil_koleksi_en']);
        });
    }
};
