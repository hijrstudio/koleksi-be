<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\LegalPage;
use App\Support\RichTextSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Konten Website → Syarat & Ketentuan / Kebijakan Privasi: isi halaman legal website (ID + EN, rich text).
 * Izin sama dengan pengaturan website lain (site-settings.*).
 */
class LegalPageController extends Controller
{
    public function edit(LegalPage $legalPage): View
    {
        Gate::authorize('site-settings.view');

        return view('pages.cms.legal-pages.edit', [
            'title' => $legalPage->title(),
            'page' => $legalPage->load('updater:id,name'),
        ]);
    }

    public function update(Request $request, LegalPage $legalPage, RichTextSanitizer $sanitizer): RedirectResponse
    {
        Gate::authorize('site-settings.update');

        $clean = [];
        foreach (['id', 'en'] as $locale) {
            $raw = $request->input("content_{$locale}");
            if ($raw !== null && ! is_string($raw)) {
                throw ValidationException::withMessages(["content_{$locale}" => 'Isi tidak valid.']);
            }
            // Sanitizer memotong input di atas batasnya tanpa pesan; tolak dulu supaya isi tidak hilang diam-diam
            if (is_string($raw) && strlen($raw) > RichTextSanitizer::MAX_INPUT_LENGTH) {
                throw ValidationException::withMessages(["content_{$locale}" => 'Isi terlalu panjang.']);
            }
            $clean["content_{$locale}"] = $sanitizer->clean($raw);
        }

        validator($clean, [
            'content_id' => ['required', 'string', 'max:'.LegalPage::MAX_CONTENT_LENGTH],
            'content_en' => ['nullable', 'string', 'max:'.LegalPage::MAX_CONTENT_LENGTH],
        ], [
            'content_id.required' => 'Isi versi Indonesia wajib diisi.',
            'max' => 'Isi terlalu panjang.',
        ])->validate();

        $legalPage->update($clean + ['updated_by' => $request->user()->id]);

        return redirect()->route('legal-pages.edit', $legalPage)
            ->with('success', $legalPage->title().' disimpan. Website diperbarui dalam beberapa menit.');
    }
}
