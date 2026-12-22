<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alamat pengiriman paket starter kit: sama dengan alamat domisili, atau ditulis sendiri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $t) {
            $t->boolean('kit_same_address')->default(true)->after('village_code');
            $t->text('kit_address')->nullable()->after('kit_same_address');   // hanya kalau beda dengan domisili
        });
    }

    public function down(): void
    {
        Schema::table('members', fn (Blueprint $t) => $t->dropColumn(['kit_same_address', 'kit_address']));
    }
};
