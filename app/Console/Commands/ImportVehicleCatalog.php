<?php

namespace App\Console\Commands;

use App\Models\MemberVehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Ganti katalog tipe kendaraan (vehicle_models) dengan data spesifikasi dari Excel, dan tambahkan merek yang
 * belum ada (logo kosong). Default = simulasi (laporan saja); data berubah hanya dengan --apply, dalam satu
 * transaksi.
 *
 * Kendaraan member DIHUBUNGKAN LAGI ke tipe baru dengan merek yang sama (lihat match()):
 *   - nama sama tanpa awalan merek ("Ioniq 9" = "Hyundai Ioniq 9"), atau
 *   - hanya SATU tipe baru yang diawali nama lama ("EQB" → "Mercedes EQB 250").
 * Beberapa varian cocok ("Ioniq 5" → Long Range / Standard Range / N) tidak ditebak. Yang tidak cocok → namanya
 * di "tipe lain" (model_other), muncul di CMS "Kendaraan di Luar Katalog" untuk ditautkan admin. Kendaraan yang
 * sudah berstatus "tipe lain" juga dicoba dihubungkan. Tidak ada pilihan member yang hilang.
 *
 * Tabel dikosongkan dengan DELETE (bukan TRUNCATE): MySQL menolak TRUNCATE tabel yang dirujuk foreign key.
 *
 *   php artisan vehicles:import-catalog            # simulasi
 *   php artisan vehicles:import-catalog --apply
 */
class ImportVehicleCatalog extends Command
{
    protected $signature = 'vehicles:import-catalog
        {--file= : Path Excel (default database/data/ev_cars_specs.xlsx)}
        {--apply : Terapkan perubahan (tanpa ini hanya simulasi)}';

    protected $description = 'Ganti katalog tipe kendaraan dari Excel spesifikasi EV & tambahkan merek yang belum ada';

    /** Merek di Excel → merek yang sudah ada di database (nama huruf kecil), lalu diganti namanya sesuai Excel. */
    private const BRAND_ALIASES = ['gac aion' => 'aion'];

    /** Koreksi data Excel yang jelas salah (merek|model huruf kecil → nilai). */
    private const FIXES = [
        // Tertulis AC 112 kW; on-board charger VinFast VF 7 = 11 kW
        'vinfast|vinfast vf 7 plus' => ['ac_kw' => 11],
    ];

    private const COLUMNS = ['no' => 'No', 'brand' => 'Brand', 'model' => 'Model', 'body_type' => 'Jenis', 'seats' => 'Seater',
        'battery_kwh' => 'Battery (kWh)', 'ac_kw' => 'Max AC (kW)', 'dc_kw' => 'Max DC (kW)', 'range_km' => 'Range (km)'];

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/ev_cars_specs.xlsx');
        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        [$rows, $skipped] = $this->readRows($path);
        $brandsInFile = $rows->pluck('brand')->unique(fn (string $b) => mb_strtolower($b))->values();
        $existing = VehicleBrand::query()->get()->keyBy(fn (VehicleBrand $b) => mb_strtolower(trim($b->name)));

        $plan = $brandsInFile->map(function (string $name) use ($existing) {
            $key = mb_strtolower($name);
            // Nama persis dulu (impor ulang setelah alias diganti nama), baru aliasnya
            $brand = $existing->get($key) ?? (isset(self::BRAND_ALIASES[$key]) ? $existing->get(self::BRAND_ALIASES[$key]) : null);

            return ['name' => $name, 'brand' => $brand, 'action' => $brand ? ($brand->name !== $name && isset(self::BRAND_ALIASES[$key]) ? 'rename' : 'existing') : 'create'];
        });

        $choices = $this->memberChoices();
        // Perkiraan hasil pencocokan (sama dengan yang dipakai saat --apply)
        $newNames = $rows->groupBy(fn (array $r) => $this->brandIdFor($plan, $r['brand']))->map(fn ($g) => $g->pluck('name')->all());
        $preview = $choices->map(fn (array $c) => $c + ['match' => $this->match($c['name'], $newNames->get($c['brand_id'], []), $this->brandNames($plan, $c['brand_id']))]);
        $unmatched = $preview->whereNull('match');

        $this->info("File: {$path}");
        $this->line("Baris model: {$rows->count()} dari {$brandsInFile->count()} merek. Dilewati (duplikat / kosong): ".count($skipped));
        foreach ($skipped as $reason) {
            $this->line("  - {$reason}");
        }
        $this->line('Merek baru: '.($plan->where('action', 'create')->pluck('name')->implode(', ') ?: '-'));
        $this->line('Merek diganti nama: '.($plan->where('action', 'rename')->map(fn ($p) => "{$p['brand']->name} → {$p['name']}")->implode(', ') ?: '-'));
        $this->line('Tipe di database sekarang: '.VehicleModel::count().' (akan diganti '.$rows->count().')');
        $this->line("Kendaraan member dengan tipe: {$choices->count()} → terhubung {$preview->whereNotNull('match')->count()}, jadi \"tipe lain\" {$unmatched->count()}");
        foreach ($unmatched->countBy(fn ($c) => "{$c['brand_name']} / {$c['name']}")->sortDesc() as $label => $n) {
            $this->line("  - {$label} ({$n} kendaraan)");
        }

        if (! $this->option('apply')) {
            $this->warn('Simulasi saja. Jalankan dengan --apply untuk menerapkan.');

            return self::SUCCESS;
        }

        try {
            $result = DB::transaction(fn () => $this->apply($rows, $plan, $choices));
        } catch (Throwable $e) {
            $this->error('Gagal, tidak ada data yang berubah: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Selesai: {$result['brands_created']} merek ditambahkan, {$result['models']} tipe diimpor, "
            ."{$result['relinked']} kendaraan member terhubung lagi, {$result['unmatched']} dipindah ke \"tipe lain\" (cek CMS Kendaraan di Luar Katalog).");

        return self::SUCCESS;
    }

    /** @return array{0: Collection<int, array<string, mixed>>, 1: list<string>} */
    private function readRows(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        $index = null;
        $rows = collect();
        $skipped = [];
        $seen = [];

        foreach ($sheet as $raw) {
            if ($index === null) {
                // Baris judul kolom ("No", "Brand", "Model", ...); baris catatan di atasnya dilewati
                if (in_array('Brand', $raw, true) && in_array('Model', $raw, true)) {
                    $index = array_map(fn (string $label) => array_search($label, $raw, true), self::COLUMNS);
                }

                continue;
            }

            $brand = trim((string) ($raw[$index['brand']] ?? ''));
            $model = trim(preg_replace('/\s+/u', ' ', (string) ($raw[$index['model']] ?? '')));
            if ($brand === '' || $model === '') {
                continue;
            }

            $key = mb_strtolower($brand).'|'.mb_strtolower($model);
            if (isset($seen[$key])) {
                $skipped[] = "duplikat: {$brand} / {$model} (No. {$raw[$index['no']]}), dipakai baris pertama";

                continue;
            }
            $seen[$key] = true;

            $number = fn (string $col, int $decimals) => is_numeric($raw[$index[$col]] ?? null) ? round((float) $raw[$index[$col]], $decimals) : null;
            $row = [
                'brand' => $brand,
                'name' => mb_substr($model, 0, 80),
                'body_type' => ($v = trim((string) ($raw[$index['body_type']] ?? ''))) !== '' ? mb_substr($v, 0, 80) : null,
                'seats' => ($v = trim((string) ($raw[$index['seats']] ?? ''))) !== '' ? mb_substr($v, 0, 20) : null,
                'battery_kwh' => $number('battery_kwh', 2),
                'ac_kw' => $number('ac_kw', 1),
                'dc_kw' => $number('dc_kw', 1) ?: null,   // 0 / kosong = tidak mendukung DC
                'range_km' => ($r = $number('range_km', 0)) !== null ? (int) $r : null,
            ];
            $rows->push(array_merge($row, self::FIXES[$key] ?? []));
        }

        if ($index === null) {
            throw new \RuntimeException('Baris judul kolom (Brand, Model) tidak ditemukan.');
        }

        return [$rows, $skipped];
    }

    /**
     * Kendaraan member yang punya tipe: terhubung ke katalog, atau "tipe lain" (diketik sendiri) dengan merek katalog.
     *
     * @return Collection<int, array{id: int, brand_id: int, brand_name: string, name: string}>
     */
    private function memberChoices(): Collection
    {
        return MemberVehicle::query()
            ->where(fn ($q) => $q->whereNotNull('vehicle_model_id')->orWhere(fn ($w) => $w->whereNotNull('vehicle_brand_id')->whereNotNull('model_other')))
            ->with(['vehicleModel:id,vehicle_brand_id,name', 'brand:id,name'])
            ->get(['id', 'vehicle_brand_id', 'vehicle_model_id', 'model_other'])
            ->map(fn (MemberVehicle $v) => [
                'id' => $v->id,
                'brand_id' => (int) ($v->vehicleModel?->vehicle_brand_id ?? $v->vehicle_brand_id),
                'brand_name' => (string) ($v->brand?->name ?? ''),
                'name' => (string) ($v->vehicleModel?->name ?? $v->model_other),
            ])
            ->filter(fn ($c) => $c['brand_id'] > 0 && $c['name'] !== '')
            ->values();
    }

    /** Nama tipe baru yang cocok untuk nama lama, atau null bila tidak ada / lebih dari satu kemungkinan. */
    private function match(string $old, array $candidates, array $brandNames): ?string
    {
        $norm = fn (string $name) => $this->normalize($name, $brandNames);
        $target = $norm($old);
        if ($target === '') {
            return null;
        }

        $exact = array_values(array_filter($candidates, fn (string $c) => $norm($c) === $target));
        if (count($exact) === 1) {
            return $exact[0];
        }
        if (count($exact) > 1) {
            return null;
        }

        $prefix = array_values(array_filter($candidates, fn (string $c) => str_starts_with($norm($c), $target.' ')));

        return count($prefix) === 1 ? $prefix[0] : null;
    }

    /** "Mercedes EQB 250" (merek Mercedes-Benz) → "eqb 250": huruf kecil, tanpa tanda baca & kata merek. */
    private function normalize(string $name, array $brandNames): string
    {
        $brandWords = [];
        foreach ($brandNames as $brand) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($brand), -1, PREG_SPLIT_NO_EMPTY) as $w) {
                $brandWords[$w] = true;
            }
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_filter($words, fn (string $w) => ! isset($brandWords[$w])));
    }

    /** Id merek di database untuk nama merek di Excel (merek baru belum punya id → 0). */
    private function brandIdFor(Collection $plan, string $brand): int
    {
        return (int) ($plan->first(fn ($p) => mb_strtolower($p['name']) === mb_strtolower($brand))['brand']?->id ?? 0);
    }

    /** Nama merek (di Excel & di database, mis. "GAC AION" dan "Aion") untuk membuang awalan merek dari nama tipe. */
    private function brandNames(Collection $plan, int $brandId): array
    {
        $p = $plan->first(fn ($p) => $p['brand']?->id === $brandId);

        return array_filter([$p['name'] ?? null, $p['brand']?->name ?? VehicleBrand::query()->whereKey($brandId)->value('name')]);
    }

    /** @return array{brands_created: int, models: int, relinked: int, unmatched: int} */
    private function apply(Collection $rows, Collection $plan, Collection $choices): array
    {
        $created = 0;
        $brandIds = [];
        foreach ($plan as $p) {
            $brand = $p['brand'];
            if ($p['action'] === 'create') {
                $brand = VehicleBrand::query()->create([
                    'name' => $p['name'], 'logo_path' => null, 'is_active' => true, 'sort_order' => VehicleBrand::nextSort(),
                ]);
                $created++;
            } elseif ($p['action'] === 'rename') {
                $brand->update(['name' => $p['name']]);
            }
            $brandIds[mb_strtolower($p['name'])] = $brand->id;
        }

        // $choices (pilihan member) sudah dicatat sebelum tipe lama dihapus (FK nullOnDelete mengosongkannya)
        VehicleModel::query()->delete();

        $now = now();
        foreach ($rows->chunk(100) as $chunk) {
            VehicleModel::query()->insert($chunk->map(fn (array $r) => [
                'vehicle_brand_id' => $brandIds[mb_strtolower($r['brand'])],
                'name' => $r['name'],
                'body_type' => $r['body_type'],
                'seats' => $r['seats'],
                'battery_kwh' => $r['battery_kwh'],
                'ac_kw' => $r['ac_kw'],
                'dc_kw' => $r['dc_kw'],
                'range_km' => $r['range_km'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all());
        }

        $byBrand = VehicleModel::query()->get(['id', 'vehicle_brand_id', 'name'])->groupBy('vehicle_brand_id');

        $relinked = 0;
        $unmatched = 0;
        foreach ($choices as $c) {
            $models = $byBrand->get($c['brand_id'], collect());
            $name = $this->match($c['name'], $models->pluck('name')->all(), $this->brandNames($plan, $c['brand_id']));
            $match = $name !== null ? $models->firstWhere('name', $name) : null;
            DB::table('member_vehicles')->where('id', $c['id'])->update($match
                ? ['vehicle_brand_id' => $match->vehicle_brand_id, 'vehicle_model_id' => $match->id, 'model_other' => null]
                : ['vehicle_model_id' => null, 'model_other' => mb_substr($c['name'], 0, 80)]);
            $match ? $relinked++ : $unmatched++;
        }

        return ['brands_created' => $created, 'models' => $rows->count(), 'relinked' => $relinked, 'unmatched' => $unmatched];
    }
}
