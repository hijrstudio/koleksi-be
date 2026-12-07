<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\MemberRenewalReminder;
use App\Notifications\MembershipReactivationInvite;
use Illuminate\Console\Command;

/**
 * Kirim SEKALI ajakan daftar ulang ke anggota tidak aktif yang belum pernah diberi tahu untuk periodenya —
 * terutama data hasil impor yang masa aktifnya sudah habis sebelum diimpor: mereka tidak pernah menerima
 * pengingat H-30/H-7/hari-H (hanya untuk anggota aktif) maupun e-mail "tidak aktif" (hanya saat status berubah).
 *
 * Aman diulang: dicatat di member_renewal_reminders (stage "reactivation", unik per anggota + periode), dan
 * anggota yang sudah menerima e-mail "tidak aktif" untuk periode yang sama dilewati. Dikirim lewat antrian dengan
 * jeda antar e-mail supaya server e-mail tidak membanjir.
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

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $gap = max(0, (int) $this->option('gap'));
        $sent = $withEmail = 0;

        $query = Member::query()
            ->registered()
            ->where('status_mode', Member::MODE_AUTO)            // status manual (mis. pengurus) tidak diajak
            ->where('status', Member::STATUS_INACTIVE)
            ->whereNotNull('paid_until')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('member_renewal_reminders as r')
                ->whereColumn('r.member_id', 'members.id')
                ->whereRaw('DATE(r.period_end) = DATE(members.paid_until)')
                ->whereIn('r.stage', [MemberRenewalReminder::STAGE_EXPIRED, MemberRenewalReminder::STAGE_REACTIVATION]));

        $this->info(($dryRun ? '[SIMULASI] ' : '').'Anggota tidak aktif yang belum pernah diberi tahu: '.(clone $query)->count());

        $query->chunkById(200, function ($members) use ($dryRun, $limit, $gap, &$sent, &$withEmail) {
            foreach ($members as $member) {
                if ($limit > 0 && $sent >= $limit) {
                    return false;
                }

                $hasEmail = filled($member->email);
                if ($dryRun) {
                    $this->line("  {$member->noLambungLabel()} {$member->nama_lengkap} — berakhir {$member->paid_until->toDateString()}".($hasEmail ? '' : ' (tanpa e-mail: lonceng saja)'));
                } elseif ($this->markSent($member)) {
                    $member->notify((new MembershipReactivationInvite)->delay(now()->addSeconds($sent * $gap)));
                } else {
                    continue;   // sudah dikirim (proses lain bersamaan)
                }

                $sent++;
                $withEmail += $hasEmail ? 1 : 0;
            }
        });

        $this->info(($dryRun ? '[SIMULASI] ' : '')."{$sent} anggota ".($dryRun ? 'akan dikirimi' : 'dikirimi')." ajakan daftar ulang ({$withEmail} lewat e-mail)."
            .(! $dryRun && $sent > 0 ? ' E-mail terkirim bertahap ±'.ceil($sent * $gap / 60).' menit lewat antrian.' : ''));

        return self::SUCCESS;
    }

    /** Catat dulu (unik per anggota + periode + tahap) supaya aman dari kiriman dobel. */
    private function markSent(Member $member): bool
    {
        return MemberRenewalReminder::query()->insertOrIgnore([
            'member_id' => $member->id,
            'period_end' => $member->paid_until->toDateString(),
            'stage' => MemberRenewalReminder::STAGE_REACTIVATION,
            'channels' => json_encode(filled($member->email) ? ['database', 'mail'] : ['database']),
            'sent_at' => now(),
        ]) === 1;
    }
}
