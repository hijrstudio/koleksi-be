<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blast Login (CMS → Member): kapan e-mail data login (kata sandi sementara baru) terakhir dikirim ke anggota.
 * Dipakai untuk masa jeda kirim ulang & mencegah kiriman dobel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $t) {
            $t->timestamp('login_invite_sent_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $t) {
            $t->dropColumn('login_invite_sent_at');
        });
    }
};
