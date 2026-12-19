<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberDue;
use App\Services\OfflineDuesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Detail Member → Riwayat Iuran: catat / batalkan iuran yang dibayar di luar website (izin members.update). */
class MemberDueController extends Controller
{
    public function __construct(private OfflineDuesService $dues) {}

    public function store(Request $request, Member $member): RedirectResponse
    {
        Gate::authorize('update', $member);
        abort_unless($member->isRegistrationApproved(), 404);

        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
            'payment_method' => ['required', Rule::in(array_keys(OfflineDuesService::METHODS))],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString(), 'after:2020-01-01'],
            'notes' => ['nullable', 'string', 'max:300'],
            'confirm_open_qris' => ['nullable', 'boolean'],
        ], [
            'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa mendatang.',
        ], [
            'period_start' => 'periode', 'payment_method' => 'metode pembayaran', 'paid_at' => 'tanggal bayar', 'notes' => 'catatan',
        ]);

        $due = $this->dues->record($member, $data, $request->user());
        $member->refresh();

        $message = "Iuran {$due->period_label} dicatat lunas."
            .($member->paid_until ? ' Masa aktif sampai '.$member->paid_until->translatedFormat('d M Y').'.' : '')
            .(filled($member->email) ? ' E-mail konfirmasi dikirim ke member.' : '');

        $redirect = redirect()->route('members.show', $member)->with('success', $message);

        return $member->isManualStatus()
            ? $redirect->with('warning', 'Status member ini masih manual, jadi tidak berubah otomatis. Kembalikan ke "Otomatis — ikuti iuran" kalau statusnya harus mengikuti iuran.')
            : $redirect;
    }

    public function cancel(Request $request, Member $member, MemberDue $due): RedirectResponse
    {
        Gate::authorize('update', $member);
        abort_unless($due->member_id === $member->id, 404);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'alasan pembatalan']);

        $due = $this->dues->cancel($member, $due, $data['reason'], $request->user());

        return redirect()->route('members.show', $member)->with('success', "Pencatatan iuran {$due->period_label} dibatalkan. Status & masa aktif member dihitung ulang.");
    }
}
