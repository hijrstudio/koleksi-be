<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\MemberRenewalReminder;
use App\Services\ReactivationInvites;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Member → Blast Renewal (ajakan daftar ulang): pratinjau anggota tidak aktif yang akan dikirimi, lalu kirim
 * (izin members.notify). Boleh diulang; tiap anggota ikut lagi setelah jeda (config membership.blast_cooldown_days).
 * Berjalan di proses web yang sudah hidup — tidak perlu `docker exec` di VPS.
 */
class ReactivationInviteController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private ReactivationInvites $invites) {}

    public function index(): View
    {
        Gate::authorize('members.notify');

        $query = $this->invites->eligible();
        $blasts = MemberRenewalReminder::query()->where(fn ($q) => $q->where('stage', MemberRenewalReminder::STAGE_REACTIVATION)
            ->orWhere('stage', 'like', ReactivationInvites::STAGE_PREFIX.'%'));

        return view('pages.cms.members.reactivation', [
            'title' => 'Blast Renewal',
            'cooldownDays' => $this->invites->cooldownDays(),
            'total' => (clone $query)->count(),
            'withEmail' => (clone $query)->whereNotNull('email')->where('email', '!=', '')->count(),
            'neverNotified' => $this->invites->neverNotified()->count(),
            'members' => $this->invites->withLastNotified(
                $query->select(['members.id', 'no_lambung', 'nama_lengkap', 'email', 'paid_until'])
            )->orderBy('paid_until')->orderBy('no_lambung')->paginate(self::PER_PAGE),
            'sentCount' => (clone $blasts)->count(),
            'lastSentAt' => (clone $blasts)->max('sent_at'),
        ]);
    }

    public function send(): RedirectResponse
    {
        Gate::authorize('members.notify');

        try {
            $result = $this->invites->send();
        } catch (LockTimeoutException) {
            return back()->with('error', 'Pengiriman lain sedang berjalan. Coba lagi beberapa menit lagi.');
        }

        if ($result['sent'] === 0) {
            return back()->with('success', 'Tidak ada anggota yang perlu dikirimi saat ini (semua baru dikirimi dalam '.$this->invites->cooldownDays().' hari terakhir).');
        }

        return back()->with('success', "Blast renewal dikirim ke {$result['sent']} anggota ({$result['with_email']} lewat e-mail). "
            .'E-mail terkirim bertahap lewat antrian, sekitar '.max(1, (int) ceil($result['sent'] * 3 / 60)).' menit.');
    }
}
