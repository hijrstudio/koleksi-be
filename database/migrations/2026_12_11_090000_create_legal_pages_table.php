<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Halaman legal website (Syarat & Ketentuan, Kebijakan Privasi): isi rich text Indonesia + English, diedit di CMS.
 * longText (bukan text 64 KB) karena dokumen legal dwibahasa bisa panjang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 50)->unique();
            $t->longText('content_id')->nullable();
            $t->longText('content_en')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $now = now();
        DB::table('legal_pages')->insert([
            ['slug' => 'syarat-ketentuan', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'kebijakan-privasi', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_pages');
    }
};
