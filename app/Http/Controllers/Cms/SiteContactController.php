<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\SiteContact;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Konten Website → Kontak & Sosial Media: alamat, e-mail, nomor HP (bisa lebih dari satu, opsional WhatsApp) dan
 * URL Instagram / LinkedIn / TikTok / YouTube yang tampil di footer website (izin site-settings.*).
 */
class SiteContactController extends Controller
{
    public function __construct(private SiteContact $contact) {}

    public function edit(): View
    {
        Gate::authorize('site-settings.view');

        return view('pages.cms.site-contact.edit', [
            'title' => 'Kontak & Sosial Media',
            'contact' => $this->contact->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('site-settings.update');

        // Baris nomor yang kosong (form repeater) dibuang dulu; teks dirapikan
        $phones = collect((array) $request->input('phones', []))
            ->map(fn ($p) => is_array($p) ? [
                'number' => Text::squish((string) ($p['number'] ?? '')),
                'label' => Text::squish((string) ($p['label'] ?? '')),
                'whatsapp' => (bool) ($p['whatsapp'] ?? false),
            ] : null)
            ->filter(fn ($p) => $p && $p['number'] !== '')
            ->values()->all();
        $request->merge([
            'phones' => $phones,
            'address' => Text::squish((string) $request->input('address', '')),
            'email' => trim((string) $request->input('email', '')),
            'socials' => array_map(fn ($v) => trim((string) $v), (array) $request->input('socials', [])),
        ]);

        $rules = [
            'address' => ['required', 'string', 'max:300'],
            'email' => ['nullable', 'email:rfc', 'max:120'],
            'phones' => ['array', 'max:'.SiteContact::MAX_PHONES],
            'phones.*.number' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ().-]{6,20}$/'],
            'phones.*.label' => ['nullable', 'string', 'max:40'],
            'phones.*.whatsapp' => ['boolean'],
        ];
        foreach (array_keys(SiteContact::SOCIAL_HOSTS) as $platform) {
            $rules["socials.{$platform}"] = ['nullable', 'string', 'max:255'];
        }

        $data = validator($request->all(), $rules, [
            'phones.max' => 'Maksimal '.SiteContact::MAX_PHONES.' nomor.',
            'phones.*.number.regex' => 'Nomor HP hanya boleh angka, spasi, +, -, titik dan tanda kurung.',
        ], [
            'address' => 'alamat', 'email' => 'e-mail', 'phones.*.number' => 'nomor HP', 'phones.*.label' => 'label nomor',
        ])->after(function (Validator $v) use ($request) {
            foreach ((array) $request->input('phones', []) as $i => $p) {
                $digits = strlen(preg_replace('/\D+/', '', (string) ($p['number'] ?? '')) ?? '');
                if ($digits < 8 || $digits > 15) {
                    $v->errors()->add("phones.{$i}.number", 'Nomor HP harus 8–15 digit.');
                }
            }
            foreach (array_keys(SiteContact::SOCIAL_HOSTS) as $platform) {
                $url = (string) ($request->input("socials.{$platform}") ?? '');
                if ($url !== '' && ! SiteContact::validSocialUrl($platform, $url)) {
                    $v->errors()->add("socials.{$platform}", 'URL '.ucfirst($platform).' harus diawali https:// dan memakai domain '.implode(' / ', SiteContact::SOCIAL_HOSTS[$platform]).'.');
                }
            }
        })->validate();

        $this->contact->save([
            'address' => $data['address'],
            'email' => $data['email'] ?? null,
            'phones' => $data['phones'] ?? [],
            'socials' => $data['socials'] ?? [],
        ], $request->user());

        return redirect()->route('site-contact.edit')->with('success', 'Kontak & sosial media disimpan. Website diperbarui dalam beberapa menit.');
    }
}
