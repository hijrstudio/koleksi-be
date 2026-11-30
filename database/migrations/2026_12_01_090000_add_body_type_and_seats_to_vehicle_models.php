<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog tipe kendaraan (sumber: database/data/ev_cars_specs.xlsx, lihat vehicles:import-catalog):
 *   body_type : jenis kendaraan, mis. "Compact SUV EV", "Medium MPV"
 *   seats     : jumlah kursi sebagai teks, mis. "5" atau "6 / 7" (beberapa konfigurasi)
 * Kapasitas baterai diperlebar ke 2 desimal (data pabrikan: 38,88 kWh, 82,56 kWh).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_models', function (Blueprint $table) {
            $table->string('body_type', 80)->nullable()->after('name');
            $table->string('seats', 20)->nullable()->after('body_type');
            $table->decimal('battery_kwh', 6, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_models', function (Blueprint $table) {
            $table->decimal('battery_kwh', 5, 1)->nullable()->change();
            $table->dropColumn(['body_type', 'seats']);
        });
    }
};
