<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Web Playbook bilingual: cover & PDF versi Inggris (opsional). Kosong → website versi EN memakai cover / PDF
 * bahasa Indonesia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guide_playbooks', function (Blueprint $table) {
            $table->string('cover_image_en')->nullable()->after('cover_image');   // disk public
            $table->string('file_pdf_en')->nullable()->after('file_pdf');         // disk private (local)
        });
    }

    public function down(): void
    {
        Schema::table('guide_playbooks', function (Blueprint $table) {
            $table->dropColumn(['cover_image_en', 'file_pdf_en']);
        });
    }
};
