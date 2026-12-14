<?php

namespace App\Services;

use App\Jobs\SendMemberLoginInvite;
use App\Models\Member;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Blast Login: e-mail data login untuk anggota HASIL IMPOR (data lama, bukan pendaftar website / tambahan CMS) yang
 * belum mengganti kata sandi awalnya — baik yang belum pernah masuk maupun yang masuk dengan kata sandi awal.
 *
 * Kata sandi awal hasil impor mudah ditebak ("Koleksi" + 4 digit No. HP) dan tersimpan sebagai hash (tidak bisa
 * dibaca ulang), jadi setiap kiriman membuat kata sandi sementara ACAK yang baru, menyimpannya, lalu mengirimkannya.
 * Kata sandi lama tidak berlaku lagi; anggota tetap diingatkan untuk menggantinya (must_change_password).
 *
 * Kata sandi dibuat di dalam job saat e-mail dikirim (SendMemberLoginInvite), jadi tidak pernah tersimpan di antrian
 * maupun log. Boleh dikirim ulang setelah jeda (config membership.blast_cooldown_days); tiap anggota ditandai
 * (login_invite_sent_at) secara atomik sebelum dikirim → klik ganda / dua admin bersamaan tidak membuat kiriman dobel.
 */
class LoginInvites
{
    /** Maksimal anggota per klik: kuota harian SMTP (Brevo gratis 300 e-mail/hari, dipakai juga e-mail lain). */
    public const MAX_BATCH = 300;

    public const DEFAULT_BATCH = 200;

    /** Huruf & angka yang tidak mirip satu sama lain (tanpa O/0, I/l/1). */
    private const PASSWORD_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    /** Calon penerima: anggota resmi hasil impor (registered_at kosong), punya e-mail, belum ganti kata sandi. */
    public function candidates(): Builder
    {
        return Member::query()
            ->registered()
            ->whereNull('registered_at')            // pendaftar website & tambahan CMS selalu punya registered_at
            ->where('must_change_password', true)
            ->whereNotNull('email')->where('email', '!=', '');
    }

    /** Yang akan dikirimi sekarang: calon penerima di luar masa jeda. */
    public function eligible(): Builder
    {
        return $this->candidates()->where(fn (Builder $q) => $this->outsideCooldown($q));
    }

    public function cooldownDays(): int
    {
        return max(0, (int) config('membership.blast_cooldown_days', 3));
    }

    /**
     * @return int jumlah anggota yang dijadwalkan
     *
     * @throws LockTimeoutException pengiriman lain sedang berjalan
     */
    public function send(int $limit = self::DEFAULT_BATCH, int $gapSeconds = 3): int
    {
        $limit = max(1, min(self::MAX_BATCH, $limit));

        return Cache::lock('members:login-invites', 300)->block(1, function () use ($limit, $gapSeconds) {
            $sent = 0;

            $this->eligible()->orderBy('id')->chunkById(200, function ($members) use ($limit, $gapSeconds, &$sent) {
                foreach ($members as $member) {
                    if ($sent >= $limit) {
                        return false;
                    }
                    if (! $this->markSent($member)) {
                        continue;
                    }

                    SendMemberLoginInvite::dispatch($member->id)->delay(now()->addSeconds($sent * $gapSeconds));
                    $sent++;
                }
            });

            return $sent;
        });
    }

    /** Kata sandi sementara format "Kx7m-P2qa": mudah diketik, selalu ada huruf besar, kecil & angka. */
    public static function makePassword(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 8; $i++) {
                $chars .= self::PASSWORD_ALPHABET[random_int(0, strlen(self::PASSWORD_ALPHABET) - 1)];
            }
        } while (! preg_match('/[A-Z]/', $chars) || ! preg_match('/[a-z]/', $chars) || ! preg_match('/\d/', $chars));

        return substr($chars, 0, 4).'-'.substr($chars, 4);
    }

    private function outsideCooldown(Builder $q): void
    {
        $q->whereNull('login_invite_sent_at')->orWhere('login_invite_sent_at', '<', now()->subDays($this->cooldownDays()));
    }

    /** Tandai dulu secara atomik (UPDATE bersyarat) supaya aman dari kiriman dobel. */
    private function markSent(Member $member): bool
    {
        return Member::query()->whereKey($member->id)
            ->where(fn (Builder $q) => $this->outsideCooldown($q))
            ->update(['login_invite_sent_at' => now()]) === 1;
    }
}
