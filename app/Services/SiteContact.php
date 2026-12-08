<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;

/**
 * Kontak & sosial media website (footer utama, footer halaman bersidebar, link Instagram di beranda).
 * Disimpan sebagai satu JSON di tabel settings (key "site.contact"), diubah di CMS (Kontak & Sosial Media).
 * Belum pernah disimpan → DEFAULTS (sama dengan isi footer sebelum bisa diedit).
 *
 *   address  : string
 *   email    : string|null
 *   phones   : list<{number: string, label: ?string, whatsapp: bool}>   (maks MAX_PHONES)
 *   socials  : {instagram|linkedin|tiktok|youtube: ?string}            (kosong = ikon disembunyikan)
 */
class SiteContact
{
    public const KEY = 'site.contact';

    public const MAX_PHONES = 5;

    /** Platform → domain yang boleh dipakai di URL-nya (beserta subdomainnya, mis. www., m., id.). */
    public const SOCIAL_HOSTS = [
        'instagram' => ['instagram.com'],
        'linkedin' => ['linkedin.com'],
        'tiktok' => ['tiktok.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
    ];

    public const DEFAULTS = [
        'address' => 'Jalan Cipinang Jaya No. 89, RT.007 RW.03 Kel. Cipinang Muara, Kec. Jatinegara, Jakarta Timur',
        'email' => 'halo@koleksi.club',
        'phones' => [
            ['number' => '0818 700 111', 'label' => null, 'whatsapp' => false],
            ['number' => '0813 1000 2000', 'label' => null, 'whatsapp' => false],
        ],
        'socials' => [
            'instagram' => 'https://www.instagram.com/koleksi.evclub',
            'linkedin' => 'https://www.linkedin.com',
            'tiktok' => 'https://www.tiktok.com',
            'youtube' => 'https://www.youtube.com',
        ],
    ];

    /** @return array{address: string, email: ?string, phones: list<array{number: string, label: ?string, whatsapp: bool}>, socials: array<string, ?string>} */
    public function get(): array
    {
        $stored = json_decode((string) Setting::get(self::KEY), true);

        return is_array($stored) ? array_replace(self::DEFAULTS, $stored, [
            'socials' => array_replace(array_fill_keys(array_keys(self::SOCIAL_HOSTS), null), (array) ($stored['socials'] ?? [])),
        ]) : self::DEFAULTS;
    }

    /** @param  array{address: string, email: ?string, phones: list<array>, socials: array<string, ?string>}  $data */
    public function save(array $data, User $admin): void
    {
        Setting::put(self::KEY, json_encode([
            'address' => $data['address'],
            'email' => $data['email'] ?: null,
            'phones' => array_values(array_map(fn (array $p) => [
                'number' => $p['number'],
                'label' => ($p['label'] ?? null) ?: null,
                'whatsapp' => (bool) ($p['whatsapp'] ?? false),
            ], $data['phones'])),
            'socials' => array_map(fn ($url) => $url ?: null, array_replace(
                array_fill_keys(array_keys(self::SOCIAL_HOSTS), null),
                array_intersect_key($data['socials'], self::SOCIAL_HOSTS),
            )),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $admin);
    }

    /** Untuk website: nomor dengan link tel: & WhatsApp siap pakai, sosial media yang kosong dibuang. */
    public function publicPayload(): array
    {
        $contact = $this->get();

        return [
            'address' => $contact['address'],
            'email' => $contact['email'],
            'phones' => array_map(fn (array $p) => $p + [
                'tel' => 'tel:'.self::e164($p['number']),
                'whatsapp_url' => $p['whatsapp'] ? 'https://wa.me/'.ltrim(self::e164($p['number']), '+') : null,
            ], $contact['phones']),
            'socials' => array_filter($contact['socials']),
        ];
    }

    /** "0818 700 111" → "+62818700111"; nomor yang sudah diawali +/kode negara dibiarkan. */
    public static function e164(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (str_starts_with(trim($number), '+')) {
            return '+'.$digits;
        }

        return '+'.(str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits);
    }

    /** URL https dengan domain platform yang benar (mis. kolom Instagram hanya instagram.com). */
    public static function validSocialUrl(string $platform, string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        foreach (self::SOCIAL_HOSTS[$platform] ?? [] as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
