<?php

use App\Models\Member;
use App\Models\MemberVehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function catalogFile(array $rows): string
{
    $sheet = (new Spreadsheet)->getActiveSheet();
    $sheet->fromArray([
        ['Notes :'],
        ['1.', 'Jarak tempuh / Range based on NEDC'],
        [],
        ['No', 'Brand', 'Model', 'Jenis', 'Seater', 'Battery (kWh)', 'Battery Type', 'Max AC (kW)', 'Max DC (kW)', 'Range (km)', 'Source'],
        ...$rows,
    ]);
    $path = tempnam(sys_get_temp_dir(), 'ev').'.xlsx';
    (new Xlsx($sheet->getParent()))->save($path);

    return $path;
}

beforeEach(function () {
    $this->hyundai = VehicleBrand::create(['name' => 'Hyundai', 'logo_path' => 'brands/hyundai.png']);
    $this->aion = VehicleBrand::create(['name' => 'Aion']);
    $this->ioniq = VehicleModel::create(['vehicle_brand_id' => $this->hyundai->id, 'name' => 'Ioniq 5']);
    $this->oldOnly = VehicleModel::create(['vehicle_brand_id' => $this->hyundai->id, 'name' => 'Kona Lama']);

    $member = Member::factory()->create(['no_lambung' => 1]);
    $plate = ['member_id' => $member->id, 'plat_kode' => 'B', 'plat_status' => 'permanen'];
    $this->keeps = MemberVehicle::create($plate + ['plat_nomor' => '1', 'vehicle_brand_id' => $this->hyundai->id, 'vehicle_model_id' => $this->ioniq->id]);
    $this->loses = MemberVehicle::create($plate + ['plat_nomor' => '2', 'vehicle_brand_id' => $this->hyundai->id, 'vehicle_model_id' => $this->oldOnly->id]);

    $this->file = catalogFile([
        [1, 'Hyundai', 'IONIQ 5', 'Crossover SUV', 5, 72.6, 'NMC', 11, 220, 451, 'https://example.test'],
        [2, 'GAC AION', 'AION Y Plus', 'Compact SUV EV', '5', 50.66, 'LFP', 7, 80, 410, null],
        [3, 'VinFast', 'VinFast VF 7 Plus', 'C-Segment SUV EV', '5', 75.3, 'LFP', 112, 150, 431, null],
        [4, 'VinFast', 'VinFast VF 3', '2-Door Micro City EV', '4', 18.64, 'LFP', 7, null, 215, null],
        [5, 'Hyundai', 'Ioniq 5', 'Duplikat', 5, 1, 'x', 1, 1, 1, null],
    ]);
});

test('the default run only reports and changes nothing', function () {
    $this->artisan('vehicles:import-catalog', ['--file' => $this->file])
        ->expectsOutputToContain('Merek baru: VinFast')
        ->expectsOutputToContain('Aion → GAC AION')
        ->expectsOutputToContain('Simulasi saja')
        ->assertSuccessful();

    expect(VehicleModel::count())->toBe(2)->and(VehicleBrand::count())->toBe(2);
});

test('apply adds missing brands, replaces models and keeps member choices', function () {
    $this->artisan('vehicles:import-catalog', ['--file' => $this->file, '--apply' => true])->assertSuccessful();

    // Merek: yang sudah ada dipakai (logo tetap), alias diganti namanya, yang baru ditambah tanpa logo
    expect(VehicleBrand::count())->toBe(3)
        ->and($this->hyundai->fresh()->logo_path)->toBe('brands/hyundai.png')
        ->and($this->aion->fresh()->name)->toBe('GAC AION')
        ->and(VehicleBrand::where('name', 'VinFast')->value('logo_path'))->toBeNull();

    // Tipe: diganti seluruhnya; duplikat dilewati; koreksi AC; baterai 2 desimal; jenis & kursi
    expect(VehicleModel::count())->toBe(4)
        ->and(VehicleModel::where('name', 'Kona Lama')->exists())->toBeFalse();
    $ioniq = VehicleModel::where('name', 'IONIQ 5')->firstOrFail();
    expect($ioniq->body_type)->toBe('Crossover SUV')->and($ioniq->seats)->toBe('5')->and($ioniq->range_km)->toBe(451);
    expect((float) VehicleModel::where('name', 'VinFast VF 7 Plus')->value('ac_kw'))->toBe(11.0)
        ->and((string) VehicleModel::where('name', 'VinFast VF 3')->value('battery_kwh'))->toBe('18.64')
        ->and(VehicleModel::where('name', 'VinFast VF 3')->value('dc_kw'))->toBeNull()
        ->and(VehicleModel::where('name', 'AION Y Plus')->value('vehicle_brand_id'))->toBe($this->aion->id);

    // Kendaraan member: nama sama (beda huruf besar) → terhubung lagi; tidak ada di Excel → "tipe lain"
    expect($this->keeps->fresh()->vehicle_model_id)->toBe($ioniq->id)
        ->and($this->loses->fresh()->vehicle_model_id)->toBeNull()
        ->and($this->loses->fresh()->model_other)->toBe('Kona Lama')
        ->and($this->loses->fresh()->vehicle_brand_id)->toBe($this->hyundai->id);
});

test('running it again is safe', function () {
    $this->artisan('vehicles:import-catalog', ['--file' => $this->file, '--apply' => true])->assertSuccessful();
    $this->artisan('vehicles:import-catalog', ['--file' => $this->file, '--apply' => true])->assertSuccessful();

    expect(VehicleBrand::count())->toBe(3)->and(VehicleModel::count())->toBe(4)
        ->and($this->keeps->fresh()->vehicleModel?->name)->toBe('IONIQ 5');
});

test('a missing file fails without touching data', function () {
    $this->artisan('vehicles:import-catalog', ['--file' => 'tidak-ada.xlsx', '--apply' => true])->assertFailed();
    expect(VehicleModel::count())->toBe(2);
});

test('member choices are matched without the brand prefix or by a single longer variant, never by guessing', function () {
    $mercedes = VehicleBrand::create(['name' => 'Mercedes-Benz']);
    $member = Member::factory()->create(['no_lambung' => 2]);
    $plate = ['member_id' => $member->id, 'plat_kode' => 'D', 'plat_status' => 'permanen'];
    $ioniq9 = VehicleModel::create(['vehicle_brand_id' => $this->hyundai->id, 'name' => 'Ioniq 9']);
    $eqb = VehicleModel::create(['vehicle_brand_id' => $mercedes->id, 'name' => 'EQB']);
    $prefixed = MemberVehicle::create($plate + ['plat_nomor' => '11', 'vehicle_brand_id' => $this->hyundai->id, 'vehicle_model_id' => $ioniq9->id]);
    $variant = MemberVehicle::create($plate + ['plat_nomor' => '12', 'vehicle_brand_id' => $mercedes->id, 'vehicle_model_id' => $eqb->id]);
    $ambiguous = MemberVehicle::create($plate + ['plat_nomor' => '13', 'vehicle_brand_id' => $this->hyundai->id, 'model_other' => 'Kona Electric']);
    $typed = MemberVehicle::create($plate + ['plat_nomor' => '14', 'vehicle_brand_id' => $mercedes->id, 'model_other' => 'eqa 250']);

    $file = catalogFile([
        [1, 'Hyundai', 'Hyundai Ioniq 9', 'Flagship 3-Row SUV', '6 / 7', 110.3, 'NMC', 11, 350, 620, null],
        [2, 'Mercedes-Benz', 'Mercedes EQB 250', 'Compact SUV', '7', 66.5, 'NMC', 11, 100, 423, null],
        [3, 'Mercedes-Benz', 'Mercedes EQA 250', 'Compact SUV', '5', 66.5, 'NMC', 11, 100, 426, null],
        [4, 'Hyundai', 'Kona Electric Long Range', 'Compact SUV', '5', 64, 'NMC', 11, 77, 448, null],
        [5, 'Hyundai', 'Kona Electric Standard Range', 'Compact SUV', '5', 39, 'NMC', 11, 77, 305, null],
    ]);

    $this->artisan('vehicles:import-catalog', ['--file' => $file])
        ->expectsOutputToContain('Hyundai / Kona Electric (1 kendaraan)')
        ->assertSuccessful();
    $this->artisan('vehicles:import-catalog', ['--file' => $file, '--apply' => true])->assertSuccessful();

    expect($prefixed->fresh()->vehicleModel?->name)->toBe('Hyundai Ioniq 9')     // tanpa awalan merek
        ->and($variant->fresh()->vehicleModel?->name)->toBe('Mercedes EQB 250')   // satu-satunya varian
        ->and($typed->fresh()->vehicleModel?->name)->toBe('Mercedes EQA 250')     // "tipe lain" ketikan member
        ->and($typed->fresh()->model_other)->toBeNull()
        ->and($ambiguous->fresh()->vehicle_model_id)->toBeNull()                 // 2 varian: tidak ditebak
        ->and($ambiguous->fresh()->model_other)->toBe('Kona Electric');
});
