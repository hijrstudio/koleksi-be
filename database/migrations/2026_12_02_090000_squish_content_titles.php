<?php

use App\Support\Text;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan judul (title: {id, en}) yang sudah tersimpan: spasi ganda / tak terlihat → satu spasi.
 * Judul baru sudah dirapikan otomatis (Models\Concerns\NormalizesTitle). Hanya baris yang berubah yang ditulis;
 * kolom lain (slug, updated_at) tidak disentuh.
 */
return new class extends Migration
{
    private const TABLES = ['news', 'guide_articles', 'events', 'guide_videos', 'event_videos', 'gallery_albums',
        'guide_infographics', 'guide_playbooks', 'hero_banners'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->select(['id', 'title'])->orderBy('id')->chunkById(200, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    $title = json_decode((string) $row->title, true);
                    if (! is_array($title)) {
                        continue;
                    }

                    $clean = array_map(fn ($v) => is_string($v) ? Text::squish($v) : $v, $title);
                    if ($clean !== $title) {
                        DB::table($table)->where('id', $row->id)->update(['title' => json_encode($clean)]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: spasi ganda tidak membawa informasi
    }
};
