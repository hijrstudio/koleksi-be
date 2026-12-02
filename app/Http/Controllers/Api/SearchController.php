<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\GuideArticle;
use App\Models\GuideVideo;
use App\Models\News;
use App\Support\AuthorLabel;
use App\Support\JsonSearch;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Pencarian website (publik): berita, artikel panduan, kegiatan, video edukasi — hanya yang tampil di website.
 *
 *   GET /search?q=&lang=id|en                 semua jenis: maks 4 per jenis + jumlah total per jenis
 *   GET /search?q=&type=news&page=2&lang=id   satu jenis, per halaman
 *
 * Yang dicari (ID & EN, tidak peka huruf besar-kecil):
 *   berita  : judul, isi, nama penulis member, media & penulis sumber (berita EV)
 *   artikel : judul, isi, nama penulis member  (penulis admin tampil "KOLEKSI", nama akunnya tidak dicari)
 *   kegiatan: judul, deskripsi, lokasi
 *   video   : judul
 * Isi hanya dicari untuk kata kunci >= 3 huruf (kata 2 huruf ada di hampir semua isi). Judul yang cocok tampil
 * lebih dulu. Hasil di-cache singkat per kata kunci + rate limit per IP. Data yang dikirim hanya untuk kartu hasil.
 */
class SearchController extends Controller
{
    public const TYPES = ['news', 'article', 'event', 'video'];

    private const PREVIEW = 4;

    private const PER_PAGE = 12;

    private const CONTENT_MIN = 3;

    private const SNIPPET = 160;

    public function __invoke(Request $request): JsonResponse
    {
        $params = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'lang' => ['nullable', Rule::in(['id', 'en'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // Spasi ganda / tak terlihat dirapikan, sama seperti judul yang disimpan (Text::squish)
        $term = Text::squish($params['q']);
        $lang = $params['lang'] ?? 'id';
        $type = $params['type'] ?? null;
        $page = (int) ($params['page'] ?? 1);
        $key = 'search:'.md5(json_encode([mb_strtolower($term), $lang, $type, $page]));

        $data = Cache::remember($key, now()->addMinutes(2), fn () => $type
            ? $this->single($type, $term, $lang, $page)
            : $this->overview($term, $lang));

        return response()->json($data);
    }

    /** @return array<string, mixed> */
    private function overview(string $term, string $lang): array
    {
        $groups = [];
        foreach (self::TYPES as $type) {
            $query = $this->query($type, $term);
            $groups[] = [
                'type' => $type,
                'total' => (clone $query)->count(),
                'items' => $this->ordered($type, $query, $term)->limit(self::PREVIEW)->get()
                    ->map(fn (Model $m) => $this->item($type, $m, $lang, $term))->values(),
            ];
        }

        return ['data' => $groups, 'total' => array_sum(array_column($groups, 'total'))];
    }

    /** @return array<string, mixed> */
    private function single(string $type, string $term, string $lang, int $page): array
    {
        $result = $this->ordered($type, $this->query($type, $term), $term)->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return [
            'data' => $result->getCollection()->map(fn (Model $m) => $this->item($type, $m, $lang, $term))->values(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ];
    }

    private function query(string $type, string $term): Builder
    {
        $authors = ['authorMember:id,nama_lengkap,nama_panggilan,no_lambung', 'authorUser:id,name'];
        $base = match ($type) {
            'news' => News::query()->published()->with($authors)
                ->select(['id', 'slug', 'category', 'title', 'summary', 'content', 'image', 'published_at', 'source_url', 'source_name',
                    'source_author', 'source_published_on', 'author_member_id', 'author_user_id']),
            'article' => GuideArticle::query()->visible()->with(['category:id,name', ...$authors])
                ->select(['id', 'guide_category_id', 'slug', 'title', 'content', 'image', 'published_at', 'author_member_id', 'author_user_id']),
            'event' => Event::query()->visible()
                ->select(['id', 'event_category_id', 'slug', 'title', 'description', 'image', 'start_date', 'end_date', 'location']),
            'video' => GuideVideo::query()->visible()
                ->select(['id', 'guide_category_id', 'title', 'thumbnail', 'youtube_id', 'created_at']),
        };

        $like = JsonSearch::likePattern($term);
        $withContent = mb_strlen($term) >= self::CONTENT_MIN;

        return $base->where(function (Builder $q) use ($type, $term, $like, $withContent) {
            JsonSearch::orWhereLike($q, ['title->id', 'title->en'], $term);
            // Judul juga cocok bila SEMUA kata kunci ada di dalamnya (tanda baca / spasi berbeda tetap ketemu)
            if ($words = $this->titleWordsSql($q, $term)) {
                $q->orWhereRaw($words[0], $words[1]);
            }

            if ($withContent && in_array($type, ['news', 'article'], true)) {
                JsonSearch::orWhereLike($q, ['content->id', 'content->en'], $term);
            }
            if (in_array($type, ['news', 'article'], true)) {
                // Penulis member (nama lengkap / panggilan). Nama akun admin tidak dicari: di website tampil "KOLEKSI".
                $q->orWhereHas('authorMember', fn (Builder $m) => $m->where(fn (Builder $n) => $n
                    ->whereRaw('lower(nama_lengkap) like ?', [$like])->orWhereRaw('lower(nama_panggilan) like ?', [$like])));
            }
            if ($type === 'news') {
                $q->orWhereRaw('lower(source_name) like ?', [$like])->orWhereRaw('lower(source_author) like ?', [$like]);
            }
            if ($type === 'event') {
                $q->orWhereRaw('lower(location) like ?', [$like]);
                if ($withContent) {
                    JsonSearch::orWhereLike($q, ['description->id', 'description->en'], $term);
                }
            }
        });
    }

    /** Judul yang cocok tampil lebih dulu, lalu urutan biasa per jenis. */
    private function ordered(string $type, Builder $query, string $term): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $like = JsonSearch::likePattern($term);
        $phrase = 'lower('.$grammar->wrap('title->id').') like ? OR lower('.$grammar->wrap('title->en').') like ?';
        // Urutan: frasa utuh di judul → semua kata di judul → cocok di isi / penulis / lainnya
        [$wordsSql, $wordsBindings] = $this->titleWordsSql($query, $term) ?? ['1 = 0', []];
        $query->orderByRaw("CASE WHEN {$phrase} THEN 0 WHEN {$wordsSql} THEN 1 ELSE 2 END", [$like, $like, ...$wordsBindings]);

        return match ($type) {
            'news' => $query->orderByNewsDate(),
            'article' => $query->orderByDesc('published_at')->orderByDesc('id'),
            'event' => $query->orderByDesc('start_date')->orderByDesc('id'),
            'video' => $query->orderByDesc('id'),
        };
    }

    /**
     * "(semua kata ada di judul ID) OR (semua kata ada di judul EN)" — hanya untuk kata kunci >= 2 kata.
     *
     * @return array{0: string, 1: list<string>}|null
     */
    private function titleWordsSql(Builder $query, string $term): ?array
    {
        $words = Text::searchWords($term);
        if (count($words) < 2) {
            return null;
        }

        $grammar = $query->getQuery()->getGrammar();
        $parts = [];
        $bindings = [];
        foreach (['title->id', 'title->en'] as $column) {
            $parts[] = '('.implode(' AND ', array_fill(0, count($words), 'lower('.$grammar->wrap($column).') like ?')).')';
            foreach ($words as $word) {
                $bindings[] = JsonSearch::likePattern($word);
            }
        }

        return ['('.implode(' OR ', $parts).')', $bindings];
    }

    /**
     * Potongan teks isi (tanpa HTML) di sekitar kata kunci; kata kunci tidak ada di isi → awal isi.
     * Hasilnya teks biasa (website menampilkannya sebagai teks, bukan HTML).
     */
    public static function snippet(?array $content, string $lang, string $term): ?string
    {
        $html = (string) ($content[$lang] ?? $content['id'] ?? '');
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('>', '> ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        if ($text === '') {
            return null;
        }

        $pos = mb_stripos($text, $term);
        if ($pos === false || $pos < self::SNIPPET / 2) {
            return mb_strlen($text) > self::SNIPPET ? rtrim(mb_substr($text, 0, self::SNIPPET)).'…' : $text;
        }

        $start = max(0, $pos - (int) (self::SNIPPET / 3));
        $part = mb_substr($text, $start, self::SNIPPET);

        return '…'.trim($part).($start + self::SNIPPET < mb_strlen($text) ? '…' : '');
    }

    /** @return array<string, mixed> */
    private function item(string $type, Model $m, string $lang, string $term): array
    {
        $text = fn (?array $value) => (string) ($value[$lang] ?? $value['id'] ?? '');
        // Penulis di kartu, sama dengan kartu berita / artikel: member "Nama (KOLEKSI 104)", admin "KOLEKSI"
        $author = fn () => AuthorLabel::for($m);

        return match ($type) {
            'news' => [
                'type' => $type,
                'slug' => $m->slug,
                'title' => $text($m->title),
                // Ringkasan; bila kata kunci hanya ada di isi, potongan isi di sekitarnya
                'excerpt' => ($summary = $text($m->summary)) !== '' && mb_stripos($summary, $term) !== false
                    ? $summary
                    : (mb_stripos(strip_tags($text($m->content)), $term) !== false ? self::snippet($m->content, $lang, $term) : ($summary ?: null)),
                'image' => $m->image_url,
                'date' => ($m->source_published_on ?? $m->published_at)?->toDateString(),
                'meta' => $m->source_name,
                'author' => $m->isExternal() ? ($m->source_author ?: null) : $author(),
                // Berita dari media lain: dibuka di situs sumbernya
                'url' => $m->isExternal() ? $m->source_url : null,
            ],
            'article' => [
                'type' => $type,
                'slug' => $m->slug,
                'title' => $text($m->title),
                'excerpt' => self::snippet($m->content, $lang, $term),
                'image' => $m->image_url,
                'date' => $m->published_at?->toDateString(),
                'meta' => is_array($m->category?->name) ? $text($m->category->name) : $m->category?->name,
                'author' => $author(),
                'url' => null,
            ],
            'event' => [
                'type' => $type,
                'slug' => $m->slug,
                'title' => $text($m->title),
                'excerpt' => self::snippet($m->description, $lang, $term),
                'image' => $m->image_url,
                'date' => $m->start_date?->toDateString(),
                'meta' => $m->location,
                'author' => null,
                'url' => null,
            ],
            'video' => [
                'type' => $type,
                'slug' => null,
                'title' => $m->titleFor($lang),
                'excerpt' => null,
                'image' => $m->thumbnail_url,
                'date' => $m->created_at?->toDateString(),
                'meta' => null,
                'author' => null,
                'url' => $m->watch_url,
            ],
        };
    }
}
