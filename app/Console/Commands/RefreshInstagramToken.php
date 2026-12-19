<?php

namespace App\Console\Commands;

use App\Services\Instagram\InstagramException;
use App\Services\Instagram\InstagramFeed;
use Illuminate\Console\Command;

/** Tiap hari: perpanjang token Instagram kalau perpanjangan terakhir sudah ≥ 7 hari (token berlaku 60 hari). */
class RefreshInstagramToken extends Command
{
    protected $signature = 'instagram:refresh-token {--force : Perpanjang sekarang walau belum 7 hari}';

    protected $description = 'Perpanjang token Instagram sebelum kedaluwarsa';

    public function handle(InstagramFeed $feed): int
    {
        try {
            $this->line($feed->refreshToken((bool) $this->option('force'))
                ? 'Token Instagram diperpanjang.'
                : 'Token Instagram belum perlu diperpanjang (atau belum terhubung).');
        } catch (InstagramException $e) {
            $this->warn('Perpanjangan token Instagram gagal: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
