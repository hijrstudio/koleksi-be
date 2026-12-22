<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nonaktif = tidak bisa login & sesi yang sedang jalan langsung ditolak (middleware cms)
            $table->boolean('is_active')->default(true)->after('password');
            // Kata sandi sementara dari admin: wajib diganti sebelum boleh membuka halaman CMS lain
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'must_change_password', 'last_login_at']);
        });
    }
};
