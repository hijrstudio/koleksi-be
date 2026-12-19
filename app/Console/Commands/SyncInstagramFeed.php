<?php

namespace App\Console\Commands;

use App\Services\Instagram\InstagramException;
use App\Services\Instagram\InstagramFeed;
use Illuminate\Console\Command;

/** Tiap jam: ambil postingan Instagram terbaru untuk beranda. Tidak melakukan apa-apa kalau belum terhubung. */
class SyncInstagramFeed extends Command
{
    protected $signature = 'instagram:sync';

    protected $description = 'Sinkronkan postingan Instagram terbaru untuk beranda website';

    public function handle(InstagramFeed $feed): int
    {
        if (! $feed->isConnected()) {
            $this->line('Instagram belum terhubung — dilewati.');

            return self::SUCCESS;
        }

        try {
            $this->info('Postingan Instagram tersinkron: '.$feed->sync().'.');
        } catch (InstagramException $e) {
            // Sudah dicatat di status (tampil di CMS); bukan error aplikasi
            $this->warn('Sinkron Instagram gagal: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
