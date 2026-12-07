<?php

namespace App\Console\Commands;

use App\Services\ReactivationInvites;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;

/**
 * Ajakan daftar ulang sekali untuk anggota tidak aktif yang belum pernah diberi tahu (lihat ReactivationInvites).
 * Sama dengan tombol CMS Member → Blast Renewal.
 *
 *   php artisan members:send-reactivation-invites --dry-run
 *   php artisan members:send-reactivation-invites
 */
class SendReactivationInvites extends Command
{
    protected $signature = 'members:send-reactivation-invites
        {--dry-run : Tampilkan saja, tidak mengirim apa pun}
        {--limit=0 : Maksimal anggota yang dikirimi (0 = semua)}
        {--gap=3 : Jeda antar e-mail dalam detik}';

    protected $description = 'Kirim sekali ajakan daftar ulang ke anggota tidak aktif yang belum pernah diberi tahu';

    public function handle(ReactivationInvites $invites): int
    {
        $limit = max(0, (int) $this->option('limit'));

        if ($this->option('dry-run')) {
            $query = $invites->eligible();
            $this->info('[SIMULASI] Anggota tidak aktif yang belum pernah diberi tahu: '.(clone $query)->count());

            $count = $withEmail = 0;
            foreach ($query->orderBy('no_lambung')->when($limit > 0, fn ($q) => $q->limit($limit))->cursor() as $member) {
                $hasEmail = filled($member->email);
                $this->line("  {$member->noLambungLabel()} {$member->nama_lengkap} — berakhir {$member->paid_until->toDateString()}".($hasEmail ? '' : ' (tanpa e-mail: lonceng saja)'));
                $count++;
                $withEmail += $hasEmail ? 1 : 0;
            }
            $this->info("[SIMULASI] {$count} anggota akan dikirimi ajakan daftar ulang ({$withEmail} lewat e-mail).");

            return self::SUCCESS;
        }

        try {
            $result = $invites->send($limit, max(0, (int) $this->option('gap')));
        } catch (LockTimeoutException) {
            $this->error('Pengiriman lain sedang berjalan. Coba lagi beberapa menit lagi.');

            return self::FAILURE;
        }

        $this->info("{$result['sent']} anggota dikirimi ajakan daftar ulang ({$result['with_email']} lewat e-mail)."
            .($result['sent'] > 0 ? ' E-mail terkirim bertahap lewat antrian.' : ''));

        return self::SUCCESS;
    }
}
