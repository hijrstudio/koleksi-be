<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\InstagramPost;
use App\Services\Instagram\InstagramException;
use App\Services\Instagram\InstagramFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Konten Website → Instagram: tempel token akses (Instagram API with Instagram Login), lihat status sinkron,
 * sinkron manual, putuskan. Izin site-settings.* (sama dengan Kontak & Sosial Media).
 */
class InstagramController extends Controller
{
    public function __construct(private InstagramFeed $feed) {}

    public function edit(): View
    {
        Gate::authorize('site-settings.view');

        return view('pages.cms.instagram.edit', [
            'title' => 'Instagram',
            'status' => $this->feed->status(),
            'posts' => InstagramPost::query()->orderByDesc('posted_at')->limit(InstagramFeed::POSTS)->get(),
        ]);
    }

    /** Tempel token baru → dicek ke Instagram → langsung sinkron. */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('site-settings.update');

        $request->merge(['token' => preg_replace('/\s+/', '', (string) $request->input('token'))]);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:1000', 'regex:/^[A-Za-z0-9._|-]+$/'],
        ], [
            'token.regex' => 'Token hanya berisi huruf, angka dan tanda . _ - |. Pastikan yang disalin adalah token akses.',
        ], ['token' => 'token']);

        try {
            $username = $this->feed->connect($data['token'], $request->user());
        } catch (InstagramException $e) {
            throw ValidationException::withMessages(['token' => $e->getMessage()]);
        }

        try {
            $count = $this->feed->sync();

            return redirect()->route('instagram.edit')
                ->with('success', "Terhubung ke @{$username}. {$count} postingan terbaru tersinkron; beranda website diperbarui dalam beberapa menit.");
        } catch (InstagramException $e) {
            return redirect()->route('instagram.edit')
                ->with('success', "Terhubung ke @{$username}.")
                ->with('error', 'Sinkron pertama gagal: '.$e->getMessage());
        }
    }

    public function sync(): RedirectResponse
    {
        Gate::authorize('site-settings.update');

        try {
            $count = $this->feed->sync();
        } catch (InstagramException $e) {
            return redirect()->route('instagram.edit')->with('error', 'Sinkron gagal: '.$e->getMessage());
        }

        return redirect()->route('instagram.edit')->with('success', "{$count} postingan terbaru tersinkron. Beranda website diperbarui dalam beberapa menit.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('site-settings.update');

        $this->feed->disconnect($request->user());

        return redirect()->route('instagram.edit')
            ->with('success', 'Instagram diputus. Postingan yang sudah tersinkron tetap tampil sampai token baru dipasang.');
    }
}
