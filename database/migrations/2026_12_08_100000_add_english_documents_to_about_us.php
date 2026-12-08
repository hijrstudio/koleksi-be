<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tentang Kami bilingual: dokumen AD/ART, Sponsor & Mitra versi Inggris (opsional). Kosong → halaman EN memakai
 * dokumen bahasa Indonesia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('about_us', function (Blueprint $table) {
            $table->string('aturan_ad_art_en')->nullable()->after('aturan_ad_art');
            $table->string('sponsor_doc_en')->nullable()->after('sponsor_doc');
            $table->string('mitra_doc_en')->nullable()->after('mitra_doc');
        });
    }

    public function down(): void
    {
        Schema::table('about_us', function (Blueprint $table) {
            $table->dropColumn(['aturan_ad_art_en', 'sponsor_doc_en', 'mitra_doc_en']);
        });
    }
};
