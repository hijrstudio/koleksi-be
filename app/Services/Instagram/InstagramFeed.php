<?php

namespace App\Services\Instagram;

use App\Models\InstagramPost;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Feed Instagram di beranda website (Instagram API with Instagram Login, akun koleksi.evclub).
 *
 * - Token ditempel admin di CMS (Konten Website → Instagram), disimpan TERENKRIPSI (APP_KEY) di tabel settings —
 *   tidak di .env dan tidak pernah ditampilkan lagi. Token berlaku 60 hari; diperpanjang otomatis tiap
 *   REFRESH_AFTER_DAYS hari (instagram:refresh-token), jadi tidak perlu login ulang selama perpanjangan berjalan.
 * - instagram:sync (tiap jam) mengambil postingan terbaru dan MENYALIN gambarnya ke storage kita, karena URL gambar
 *   dari Instagram kedaluwarsa dalam beberapa hari. Video / Reels memakai gambar sampulnya.
 * - Website membaca GET /api/v1/instagram-posts (cache, dibuang tiap sinkron). Belum ada postingan → website memakai
 *   gambar cadangannya sendiri.
 */
class InstagramFeed
{
    public const CONNECTION_KEY = 'instagram.connection';   // JSON terenkripsi: token + akun

    public const STATUS_KEY = 'instagram.status';           // JSON biasa: hasil sinkron terakhir (tanpa rahasia)

    public const CACHE_KEY = 'instagram:posts';

    public const POSTS = 6;

    public const REFRESH_AFTER_DAYS = 7;

    /** Diambil lebih banyak dari POSTS: postingan tanpa gambar dilewati. */
    private const FETCH = 12;

    private const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    /** Gambar hanya diunduh dari CDN Meta (bukan URL sembarang). */
    private const IMAGE_HOSTS = ['cdninstagram.com', 'fbcdn.net'];

    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return array{token: string, user_id: ?string, username: ?string, connected_at: string, refreshed_at: ?string, expires_at: ?string}|null */
    public function connection(): ?array
    {
        $raw = Setting::get(self::CONNECTION_KEY);
        if (! $raw) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($raw), true);
        } catch (Throwable) {
            return null;   // APP_KEY berganti → anggap belum terhubung (admin tempel token lagi)
        }

        return is_array($data) && ! empty($data['token']) ? $data : null;
    }

    public function isConnected(): bool
    {
        return $this->connection() !== null;
    }

    /** Untuk halaman CMS — tanpa token. */
    public function status(): array
    {
        $conn = $this->connection();
        $status = json_decode((string) Setting::get(self::STATUS_KEY), true) ?: [];

        return [
            'connected' => $conn !== null,
            'username' => $conn['username'] ?? null,
            'connected_at' => $this->date($conn['connected_at'] ?? null),
            'refreshed_at' => $this->date($conn['refreshed_at'] ?? null),
            'expires_at' => $this->date($conn['expires_at'] ?? null),
            'last_synced_at' => $this->date($status['last_synced_at'] ?? null),
            'last_error' => $status['last_error'] ?? null,
            'last_error_at' => $this->date($status['last_error_at'] ?? null),
            'needs_reconnect' => (bool) ($status['needs_reconnect'] ?? false),
        ];
    }

    /** Simpan token baru setelah dicek ke Instagram. Mengembalikan username akun. */
    public function connect(string $token, User $admin): string
    {
        $me = $this->call($token, $this->versioned('/me'), ['fields' => 'user_id,username']);

        if (empty($me['username'])) {
            throw new InstagramException('Token tidak dikenali Instagram. Pastikan token disalin lengkap.', true);
        }

        $this->saveConnection([
            'token' => $token,
            'user_id' => isset($me['user_id']) ? (string) $me['user_id'] : (isset($me['id']) ? (string) $me['id'] : null),
            'username' => (string) $me['username'],
            'connected_at' => now()->toIso8601String(),
            'refreshed_at' => null,
            'expires_at' => null,   // belum diketahui sampai perpanjangan pertama (token baru ± 60 hari)
        ], $admin);
        $this->saveStatus(['needs_reconnect' => false, 'last_error' => null, 'last_error_at' => null]);

        return (string) $me['username'];
    }

    /** Hapus token. Postingan yang sudah tersalin tetap tampil sampai token baru dipasang. */
    public function disconnect(User $admin): void
    {
        Setting::put(self::CONNECTION_KEY, null, $admin);
        $this->saveStatus(['needs_reconnect' => false, 'last_error' => null, 'last_error_at' => null]);
    }

    /**
     * Ambil postingan terbaru → salin gambar baru → buang postingan lama beserta gambarnya.
     *
     * @return int jumlah postingan yang tampil
     */
    public function sync(): int
    {
        $conn = $this->connection() ?? throw new InstagramException('Instagram belum terhubung.');
        $token = $conn['token'];

        try {
            $data = $this->call($token, $this->versioned('/me/media'), [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,children{media_type,media_url,thumbnail_url}',
                'limit' => self::FETCH,
            ]);
            $items = $this->usableItems((array) ($data['data'] ?? []));

            $kept = [];
            foreach ($items as $item) {
                $post = InstagramPost::query()->where('ig_id', $item['id'])->first();
                $path = $post && Storage::disk(InstagramPost::DISK)->exists($post->image_path)
                    ? $post->image_path
                    : $this->download($item['id'], $item['image']);
                if (! $path) {
                    continue;
                }
                if ($post && $post->image_path !== $path) {
                    Storage::disk(InstagramPost::DISK)->delete($post->image_path);
                }

                InstagramPost::query()->updateOrCreate(['ig_id' => $item['id']], [
                    'media_type' => $item['media_type'],
                    'caption' => $item['caption'],
                    'permalink' => $item['permalink'],
                    'image_path' => $path,
                    'posted_at' => $item['posted_at'],
                ]);
                $kept[] = $item['id'];
            }

            if ($kept === [] && $items->isNotEmpty()) {
                throw new InstagramException('Gambar postingan gagal diunduh dari Instagram. Coba sinkron lagi nanti.');
            }

            InstagramPost::query()->whereNotIn('ig_id', $kept)->get()->each(function (InstagramPost $old) {
                Storage::disk(InstagramPost::DISK)->delete($old->image_path);
                $old->delete();
            });
        } catch (InstagramException $e) {
            $this->recordError($e);
            throw $e;
        }

        Cache::forget(self::CACHE_KEY);
        $this->saveStatus(['last_synced_at' => now()->toIso8601String(), 'last_error' => null, 'last_error_at' => null, 'needs_reconnect' => false]);

        return count($kept);
    }

    /**
     * Perpanjang token (60 hari lagi). Default hanya kalau perpanjangan terakhir ≥ REFRESH_AFTER_DAYS hari lalu;
     * Instagram menolak token yang umurnya < 24 jam.
     *
     * @return bool true kalau diperpanjang
     */
    public function refreshToken(bool $force = false): bool
    {
        $conn = $this->connection();
        if (! $conn) {
            return false;
        }

        $connectedAt = Carbon::parse($conn['connected_at']);
        $last = Carbon::parse($conn['refreshed_at'] ?? $conn['connected_at']);
        if ($connectedAt->gt(now()->subDay()) || (! $force && $last->gt(now()->subDays(self::REFRESH_AFTER_DAYS)))) {
            return false;
        }

        try {
            $data = $this->call($conn['token'], '/refresh_access_token', ['grant_type' => 'ig_refresh_token']);
            if (empty($data['access_token'])) {
                throw new InstagramException('Instagram tidak mengembalikan token baru.');
            }
        } catch (InstagramException $e) {
            $this->recordError($e);
            throw $e;
        }

        $this->saveConnection(array_replace($conn, [
            'token' => (string) $data['access_token'],
            'refreshed_at' => now()->toIso8601String(),
            'expires_at' => isset($data['expires_in']) ? now()->addSeconds((int) $data['expires_in'])->toIso8601String() : null,
        ]));

        return true;
    }

    /** @return list<array{id: string, image: string, caption: ?string, href: string, type: string, posted_at: ?string}> */
    public function publicPosts(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => InstagramPost::query()
            ->orderByDesc('posted_at')->orderByDesc('id')
            ->limit(self::POSTS)->get()
            ->map(fn (InstagramPost $p) => [
                'id' => $p->ig_id,
                'image' => $p->image_url,
                'caption' => $p->caption ? Str::limit($p->caption, 300) : null,
                'href' => $p->permalink,
                'type' => $p->media_type,
                'posted_at' => $p->posted_at?->toIso8601String(),
            ])->all());
    }

    /** Postingan dengan ID, link & gambar yang valid; maks POSTS. */
    private function usableItems(array $data): Collection
    {
        return collect($data)
            ->filter(fn ($m) => is_array($m))
            ->map(fn (array $m) => [
                'id' => (string) ($m['id'] ?? ''),
                'media_type' => (string) ($m['media_type'] ?? 'IMAGE'),
                'caption' => isset($m['caption']) ? mb_substr(trim((string) $m['caption']), 0, 2200) : null,
                'permalink' => (string) ($m['permalink'] ?? ''),
                'image' => $this->imageSource($m),
                'posted_at' => isset($m['timestamp']) ? Carbon::parse($m['timestamp']) : null,
            ])
            ->filter(fn (array $m) => preg_match('/^\d{1,64}$/', $m['id'])
                && $m['image']
                && preg_match('#^https://(www\.)?instagram\.com/#', $m['permalink']))
            ->take(self::POSTS)
            ->values();
    }

    /** Gambar postingan: foto → media_url; video / Reels → sampul; carousel → item pertama. */
    private function imageSource(array $m): ?string
    {
        $pick = fn (array $x) => ($x['media_type'] ?? null) === 'VIDEO' ? ($x['thumbnail_url'] ?? null) : ($x['media_url'] ?? null);

        if (($m['media_type'] ?? null) === 'CAROUSEL_ALBUM' && ! empty($m['children']['data'][0])) {
            $url = $pick($m['children']['data'][0]);
        } else {
            $url = $pick($m);
        }

        return is_string($url) && $url !== '' ? $url : null;
    }

    /** Salin gambar dari CDN Meta ke storage kita. Null kalau gagal / bukan gambar / terlalu besar. */
    private function download(string $igId, string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = str_starts_with($url, 'https://') && collect(self::IMAGE_HOSTS)
            ->contains(fn (string $h) => $host === $h || str_ends_with($host, '.'.$h));
        if (! $allowed) {
            return null;
        }

        try {
            $response = Http::timeout(20)->connectTimeout(5)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable) {
            return null;
        }

        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $body = $response->body();
        if (! $response->successful() || ! isset(self::IMAGE_TYPES[$type]) || $body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        // Nama acak: gambar yang diganti dapat URL baru (cache browser / CDN tidak menampilkan yang lama)
        $path = InstagramPost::DIR.'/'.$igId.'-'.Str::lower(Str::random(8)).'.'.self::IMAGE_TYPES[$type];
        Storage::disk(InstagramPost::DISK)->put($path, $body);

        return $path;
    }

    /** GET ke Graph API → array. Semua kegagalan jadi InstagramException (pesan exception asli bisa memuat URL + token). */
    private function call(string $token, string $path, array $query): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('services.instagram.graph_url'), '/'))
                ->timeout(15)->connectTimeout(5)->acceptJson()
                ->get($path, $query + ['access_token' => $token]);
        } catch (Throwable) {
            throw new InstagramException('Tidak bisa menghubungi Instagram. Coba lagi beberapa saat lagi.');
        }

        return $this->json($response, $token);
    }

    private function versioned(string $path): string
    {
        return '/'.trim((string) config('services.instagram.graph_version'), '/').$path;
    }

    /** Jawaban Instagram → array, atau InstagramException dengan pesan yang bisa dipahami admin (tanpa token). */
    private function json(Response $response, string $token): array
    {
        if ($response->successful()) {
            return (array) $response->json();
        }

        $error = (array) $response->json('error');
        $code = (int) ($error['code'] ?? 0);
        $detail = str_replace($token, '***', Str::limit((string) ($error['message'] ?? 'HTTP '.$response->status()), 200));

        throw match (true) {
            $code === 190 => new InstagramException('Token tidak berlaku lagi (kedaluwarsa atau dicabut). Buat token baru di Meta for Developers lalu tempel di sini.', true),
            in_array($code, [4, 17, 32, 613], true) => new InstagramException('Instagram membatasi permintaan sementara. Sinkron otomatis akan mencoba lagi nanti.'),
            default => new InstagramException('Instagram menolak permintaan: '.$detail),
        };
    }

    private function recordError(InstagramException $e): void
    {
        $this->saveStatus([
            'last_error' => $e->getMessage(),
            'last_error_at' => now()->toIso8601String(),
            'needs_reconnect' => $e->tokenInvalid,
        ]);
    }

    private function saveConnection(array $conn, ?User $admin = null): void
    {
        Setting::put(self::CONNECTION_KEY, Crypt::encryptString(json_encode($conn, JSON_UNESCAPED_SLASHES)), $admin);
    }

    private function saveStatus(array $changes): void
    {
        $current = json_decode((string) Setting::get(self::STATUS_KEY), true) ?: [];
        Setting::put(self::STATUS_KEY, json_encode(array_replace($current, $changes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function date(?string $iso): ?Carbon
    {
        return $iso ? Carbon::parse($iso) : null;
    }
}
