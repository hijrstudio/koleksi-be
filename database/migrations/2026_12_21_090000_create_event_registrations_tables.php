<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran kegiatan berbayar: pengaturan harga di events, satu pendaftaran per member berisi beberapa peserta
 * (keluarga), dan pembayaran QRIS yang menunjuk ke pendaftarannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $t) {
            $t->boolean('registration_open')->default(false)->after('registration_info');
            $t->date('registration_closes_at')->nullable()->after('registration_open');     // WIB, inklusif; null = H-1
            $t->unsignedInteger('quota')->nullable()->after('registration_closes_at');       // null = tanpa batas
            $t->unsignedInteger('price_adult')->default(0)->after('quota');
            $t->unsignedInteger('price_child')->nullable()->after('price_adult');            // null = sama dengan dewasa
            $t->unsignedTinyInteger('child_max_age')->default(12)->after('price_child');     // di bawah usia ini = anak
            $t->unsignedTinyInteger('toddler_max_age')->default(5)->after('child_max_age');  // di bawah usia ini = balita (Rp 0)
            $t->boolean('shirt_size_enabled')->default(false)->after('toddler_max_age');
        });

        Schema::create('event_registrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained()->restrictOnDelete();
            $t->foreignId('member_id')->constrained()->cascadeOnDelete();
            $t->string('code', 32)->unique();
            $t->string('status', 12)->default('pending');          // pending | confirmed | cancelled
            $t->string('phone', 20);
            $t->unsignedSmallInteger('persons');
            $t->unsignedInteger('total');
            $t->dateTime('held_until')->nullable();                // kursi ditahan selama QR masih berlaku
            $t->string('payment_method', 12)->nullable();          // online | transfer | cash | free
            $t->dateTime('paid_at')->nullable();
            $t->dateTime('confirmed_at')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 500)->nullable();
            $t->dateTime('refunded_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();

            $t->index(['event_id', 'status']);
            $t->index(['member_id', 'status']);
        });

        Schema::create('event_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_registration_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('category', 10);                            // adult | child | toddler
            $t->unsignedTinyInteger('age')->nullable();            // hanya anak & balita
            $t->unsignedInteger('price');                          // harga saat mendaftar
            $t->string('shirt_size', 5)->nullable();
            $t->timestamps();
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('event_registration_id')->nullable()->after('member_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('event_registration_id'));
        Schema::dropIfExists('event_participants');
        Schema::dropIfExists('event_registrations');
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn([
            'registration_open', 'registration_closes_at', 'quota', 'price_adult', 'price_child',
            'child_max_age', 'toddler_max_age', 'shirt_size_enabled',
        ]));
    }
};
