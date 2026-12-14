<?php

namespace App\Jobs;

use App\Models\Member;
use App\Notifications\MemberLoginInvite;
use App\Services\LoginInvites;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu e-mail Blast Login (lihat LoginInvites). Kata sandi sementara dibuat DI SINI, bukan saat blast, sehingga:
 *  - antrian hanya menyimpan ID anggota (kata sandi tidak pernah tersimpan di tabel jobs / log);
 *  - kata sandi lama baru diganti saat e-mail benar-benar dikirim. Gagal kirim → transaksi dibatalkan, kata sandi
 *    lama tetap berlaku.
 */
class SendMemberLoginInvite implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $memberId) {}

    public function handle(): void
    {
        $member = app(LoginInvites::class)->candidates()->whereKey($this->memberId)->first();

        // Sudah ganti kata sandi / dihapus / e-mail dikosongkan sejak blast → jangan diganti
        if (! $member) {
            return;
        }

        $password = LoginInvites::makePassword();

        DB::transaction(function () use ($member, $password) {
            $member->password = $password;                 // di-hash otomatis (cast 'hashed')
            $member->must_change_password = true;
            $member->save();

            $member->notifyNow(new MemberLoginInvite($password));
        });
    }

    /** Gagal terus → boleh ikut blast berikutnya tanpa menunggu masa jeda. */
    public function failed(?Throwable $e): void
    {
        Member::query()->whereKey($this->memberId)->update(['login_invite_sent_at' => null]);
    }
}
