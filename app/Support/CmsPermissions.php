<?php

namespace App\Support;

/**
 * Satu-satunya daftar hak akses CMS: modul (menu) + aksi yang tersedia, dikelompokkan seperti sidebar.
 *
 * Menambah modul baru cukup di sini: RoleSeeder membuat permission-nya ("{modul}.{aksi}"),
 * dan checklist di halaman Grup Akses ikut menampilkannya. Jangan lupa cek di controller/policy
 * & 'can' di MenuHelper memakai nama permission yang sama.
 */
final class CmsPermissions
{
    /** Role bawaan yang mem-bypass semua permission (Gate::before) — tidak bisa diubah/dihapus dari CMS. */
    public const SUPER_ADMIN = 'super-admin';

    /** Label aksi umum; label khusus per modul ditulis di GROUPS. */
    private const ACTION_LABELS = [
        'view' => 'Lihat',
        'create' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'export' => 'Ekspor',
    ];

    /**
     * grup => [modul => ['label' => ..., 'actions' => [aksi => label|null]]]. null = pakai ACTION_LABELS.
     *
     * @var array<string, array<string, array{label: string, hint?: string, actions: array<string, ?string>}>>
     */
    private const GROUPS = [
        'Members' => [
            'members' => [
                'label' => 'Member',
                'hint' => 'Daftar member, kendaraan di luar katalog, iuran, blast renewal & login',
                'actions' => [
                    'view' => null,
                    'create' => null,
                    'update' => 'Ubah data & pengaturan',
                    'update-status' => 'Ubah status',
                    'delete' => null,
                    'notify' => 'Kirim blast',
                ],
            ],
            'transactions' => [
                'label' => 'Laporan Transaksi',
                'actions' => ['view' => null, 'export' => null, 'verify' => 'Cek status ke YODU'],
            ],
            'forum-discussions' => [
                'label' => 'Forum · Diskusi',
                'actions' => ['view' => null, 'create' => null, 'update' => 'Ubah & moderasi', 'delete' => null],
            ],
            'forum-polls' => [
                'label' => 'Forum · Polling & Voting',
                'actions' => ['view' => null, 'create' => null, 'update' => 'Ubah, tutup & buka', 'delete' => null],
            ],
            'forum-categories' => ['label' => 'Forum · Kategori', 'actions' => self::CRUD],
        ],
        'Content Website' => [
            'hero-banners' => ['label' => 'Hero Banner', 'actions' => self::CRUD],
            'about-us' => ['label' => 'Tentang Kami', 'actions' => ['view' => null, 'update' => null]],
            'site-settings' => [
                'label' => 'Pengaturan Website',
                'hint' => 'Kontak & sosial media, Instagram, Syarat & Ketentuan, Kebijakan Privasi',
                'actions' => ['view' => null, 'update' => null],
            ],
            'management' => ['label' => 'Kepengurusan', 'actions' => self::CRUD],
            'faqs' => ['label' => 'FAQs', 'actions' => self::CRUD],
            'guide-categories' => ['label' => 'Panduan · Kategori', 'actions' => self::CRUD],
            'guide-articles' => ['label' => 'Panduan · Artikel', 'actions' => self::CRUD],
            'guide-videos' => ['label' => 'Panduan · Video Edukasi', 'actions' => self::CRUD],
            'guide-infographics' => ['label' => 'Panduan · Infografis', 'actions' => self::CRUD],
            'guide-playbooks' => ['label' => 'Panduan · Web Playbook', 'actions' => self::CRUD],
            'guide-regulations' => ['label' => 'Panduan · Dokumen Regulasi', 'actions' => self::CRUD],
            'news' => ['label' => 'Berita', 'actions' => self::CRUD],
            'event-categories' => ['label' => 'Kegiatan · Kategori', 'actions' => self::CRUD],
            'events' => ['label' => 'Kegiatan · Event', 'actions' => self::CRUD],
            'event-registrations' => [
                'label' => 'Kegiatan · Peserta',
                'actions' => ['view' => null, 'export' => null, 'update' => 'Catat bayar, batal & refund'],
            ],
            'event-videos' => ['label' => 'Kegiatan · Video', 'actions' => self::CRUD],
            'gallery-albums' => ['label' => 'Kegiatan · Galeri Foto', 'actions' => self::CRUD],
            'partners' => ['label' => 'Partner', 'actions' => self::CRUD],
            'sponsors' => ['label' => 'Sponsor', 'actions' => self::CRUD],
            'spklu-operators' => ['label' => 'SPKLU', 'actions' => self::CRUD],
            'vehicle-brands' => ['label' => 'EV Garage · Merek', 'actions' => self::CRUD],
            'vehicle-models' => ['label' => 'EV Garage · Tipe & Spesifikasi', 'actions' => self::CRUD],
        ],
        'Pengaturan' => [
            'users' => ['label' => 'User CMS', 'actions' => self::CRUD],
            'roles' => ['label' => 'Grup Akses', 'actions' => self::CRUD],
        ],
    ];

    private const CRUD = ['view' => null, 'create' => null, 'update' => null, 'delete' => null];

    /**
     * Untuk checklist: grup => daftar modul beserta aksi berlabel.
     *
     * @return array<string, list<array{key: string, label: string, hint: ?string, actions: list<array{name: string, label: string}>}>>
     */
    public static function grouped(): array
    {
        $result = [];

        foreach (self::GROUPS as $group => $modules) {
            foreach ($modules as $key => $module) {
                $actions = [];
                foreach ($module['actions'] as $action => $label) {
                    $actions[] = [
                        'name' => "{$key}.{$action}",
                        'label' => $label ?? self::ACTION_LABELS[$action] ?? $action,
                    ];
                }

                $result[$group][] = [
                    'key' => $key,
                    'label' => $module['label'],
                    'hint' => $module['hint'] ?? null,
                    'actions' => $actions,
                ];
            }
        }

        return $result;
    }

    /**
     * Semua nama permission ("modul.aksi").
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $names = [];

        foreach (self::GROUPS as $modules) {
            foreach ($modules as $key => $module) {
                foreach (array_keys($module['actions']) as $action) {
                    $names[] = "{$key}.{$action}";
                }
            }
        }

        return $names;
    }
}
