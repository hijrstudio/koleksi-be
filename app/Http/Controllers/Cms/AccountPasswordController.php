<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\AccountPasswordRequest;
use App\Services\CmsAccessService;
use App\Support\CmsPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ganti kata sandi akun CMS sendiri (wajib bila masih memakai kata sandi sementara dari admin). */
class AccountPasswordController extends Controller
{
    public function __construct(private readonly CmsAccessService $access) {}

    public function edit(Request $request): View
    {
        return view('pages.cms.account.password', [
            'title' => 'Ganti Kata Sandi',
            'mustChange' => $request->user()->must_change_password,
            'passwordHint' => CmsPassword::HINT,
        ]);
    }

    public function update(AccountPasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill([
            'password' => $request->validated('password'),
            'must_change_password' => false,
        ])->save();

        // Sesi di perangkat lain ikut diputus; sesi ini tetap login dengan ID baru
        $request->session()->regenerate();
        $this->access->endSessions($user, $request->session()->getId());
        $this->access->audit($user, 'own password changed', ['user_id' => $user->id]);

        return redirect()->route('dashboard')->with('success', 'Kata sandi berhasil diganti.');
    }
}
