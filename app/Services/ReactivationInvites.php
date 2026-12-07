<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberRenewalReminder;
use App\Notifications\MembershipReactivationInvite;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;

/**
 * Blast Renewal: ajakan daftar ulang untuk anggota yang TIDAK AKTIF — termasuk data hasil impor yang masa aktifnya
 * habis sebelum diimpor (tidak pernah menerima pengingat H-30/H-7/hari-H yang hanya untuk anggota aktif, maupun
 * e-mail "tidak aktif" yang hanya saat status berubah).
 *
 * Boleh dikirim ulang, tapi tiap anggota baru ikut lagi setelah jeda (config membership.blast_cooldown_days, default
 * 3 hari) sejak e-mail perpanjangan terakhirnya (blast atau "tidak aktif"). Setiap kiriman dicatat per hari
 * (stage "blast:YYYYMMDD") sebelum dikirim → klik ganda / dua admin bersamaan tidak membuat kiriman dobel.
 *
 * Dipakai tombol CMS (Member → Blast Renewal) dan `members:send-reactivation-invites`.
 */
class ReactivationInvites
{
    public const STAGE_PREFIX = 'blast:';

    /** Anggota yang akan dikirimi: resmi, mode otomatis, tidak aktif, tidak menerima e-mail perpanjangan dalam masa jeda. */
    public function eligible(): Builder
    {
        return Member::query()
            ->registered()
            ->where('status_mode', Member::MODE_AUTO)            // status manual (mis. pengurus) tidak diajak
            ->where('status', Member::STATUS_INACTIVE)
            ->whereNotNull('paid_until')
            ->whereNotExists(fn (QueryBuilder $q) => $this->notices($q)->selectRaw('1')->where('r.sent_at', '>=', now()->subDays($this->cooldownDays())));
    }

    /** Dari yang akan dikirimi: yang belum pernah menerima e-mail perpanjangan sama sekali. */
    public function neverNotified(): Builder
    {
        return $this->eligible()->whereNotExists(fn (QueryBuilder $q) => $this->notices($q)->selectRaw('1'));
    }

    /** Tambah kolom last_notified_at (e-mail perpanjangan terakhir: blast / "tidak aktif"). */
    public function withLastNotified(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('members.*');
        }

        return $query->addSelect(['last_notified_at' => fn (QueryBuilder $q) => $this->notices($q)->selectRaw('MAX(r.sent_at)')]);
    }

    public function cooldownDays(): int
    {
        return max(0, (int) config('membership.blast_cooldown_days', 3));
    }

    /**
     * @return array{sent: int, with_email: int}
     *
     * @throws LockTimeoutException pengiriman lain sedang berjalan
     */
    public function send(int $limit = 0, int $gapSeconds = 3): array
    {
        // Satu pengiriman pada satu waktu (klik ganda / dua admin bersamaan)
        return Cache::lock('members:reactivation-invites', 300)->block(1, function () use ($limit, $gapSeconds) {
            $sent = $withEmail = 0;

            $this->eligible()->chunkById(200, function ($members) use ($limit, $gapSeconds, &$sent, &$withEmail) {
                foreach ($members as $member) {
                    if ($limit > 0 && $sent >= $limit) {
                        return false;
                    }
                    if (! $this->markSent($member)) {
                        continue;
                    }

                    $member->notify((new MembershipReactivationInvite)->delay(now()->addSeconds($sent * $gapSeconds)));
                    $sent++;
                    $withEmail += filled($member->email) ? 1 : 0;
                }
            });

            return ['sent' => $sent, 'with_email' => $withEmail];
        });
    }

    /** E-mail perpanjangan untuk anggota ini (blast lama "reactivation", blast harian, atau "tidak aktif"). */
    private function notices(QueryBuilder $q): QueryBuilder
    {
        return $q->from('member_renewal_reminders as r')->whereColumn('r.member_id', 'members.id')
            ->where(fn (QueryBuilder $w) => $w->whereIn('r.stage', [MemberRenewalReminder::STAGE_EXPIRED, MemberRenewalReminder::STAGE_REACTIVATION])
                ->orWhere('r.stage', 'like', self::STAGE_PREFIX.'%'));
    }

    /** Catat dulu (unik per anggota + periode + hari) supaya aman dari kiriman dobel. */
    private function markSent(Member $member): bool
    {
        return MemberRenewalReminder::query()->insertOrIgnore([
            'member_id' => $member->id,
            'period_end' => $member->paid_until->toDateString(),
            'stage' => self::STAGE_PREFIX.now('Asia/Jakarta')->format('Ymd'),
            'channels' => json_encode(filled($member->email) ? ['database', 'mail'] : ['database']),
            'sent_at' => now(),
        ]) === 1;
    }
}
