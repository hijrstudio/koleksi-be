<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\LoginInvites;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Member → Blast Login: kirim data login (kata sandi sementara baru) ke anggota hasil impor yang belum mengganti
 * kata sandi (izin members.notify). Per klik dibatasi supaya kuota harian SMTP tidak habis.
 */
class LoginInviteController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private LoginInvites $invites) {}

    public function index(): View
    {
        Gate::authorize('members.notify');

        $eligible = $this->invites->eligible();

        return view('pages.cms.members.login-invites', [
            'title' => 'Blast Login',
            'cooldownDays' => $this->invites->cooldownDays(),
            'total' => (clone $eligible)->count(),
            'candidates' => $this->invites->candidates()->count(),
            'neverLoggedIn' => (clone $eligible)->whereNull('last_login_at')->count(),
            'neverSent' => (clone $eligible)->whereNull('login_invite_sent_at')->count(),
            'members' => $this->invites->candidates()
                ->select(['id', 'no_lambung', 'nama_lengkap', 'email', 'last_login_at', 'login_invite_sent_at'])
                ->orderByRaw('login_invite_sent_at IS NOT NULL')->orderBy('no_lambung')
                ->paginate(self::PER_PAGE),
            'defaultBatch' => min(LoginInvites::DEFAULT_BATCH, max(1, (clone $eligible)->count())),
            'maxBatch' => LoginInvites::MAX_BATCH,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        Gate::authorize('members.notify');

        $data = $request->validate([
            'limit' => ['required', 'integer', 'min:1', 'max:'.LoginInvites::MAX_BATCH],
        ], [], ['limit' => 'jumlah anggota']);

        try {
            $sent = $this->invites->send((int) $data['limit']);
        } catch (LockTimeoutException) {
            return back()->with('error', 'Pengiriman lain sedang berjalan. Coba lagi beberapa menit lagi.');
        }

        if ($sent === 0) {
            return back()->with('success', 'Tidak ada anggota yang perlu dikirimi saat ini (semua baru dikirimi dalam '.$this->invites->cooldownDays().' hari terakhir).');
        }

        return back()->with('success', "Blast login dijadwalkan untuk {$sent} anggota. E-mail berisi kata sandi baru terkirim bertahap lewat antrian, "
            .'sekitar '.max(1, (int) ceil($sent * 3 / 60)).' menit.');
    }
}
