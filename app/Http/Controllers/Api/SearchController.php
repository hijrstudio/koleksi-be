<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\GuideArticle;
use App\Models\GuideVideo;
use App\Models\News;
use App\Support\JsonSearch;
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
 *   berita  : judul, isi, nama penulis (member / admin), media & penulis sumber (berita EV)
 *   artikel : judul, isi, nama penulis (member / admin)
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

        $term = preg_replace('/\s+/u', ' ', trim($params['q']));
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
        $authors = ['authorMember:id,nama_lengkap,nama_panggilan', 'authorUser:id,name'];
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

            if ($withContent && in_array($type, ['news', 'article'], true)) {
                JsonSearch::orWhereLike($q, ['content->id', 'content->en'], $term);
            }
            if (in_array($type, ['news', 'article'], true)) {
                // Penulis: member (nama lengkap / panggilan) atau admin
                $q->orWhereHas('authorMember', fn (Builder $m) => $m->where(fn (Builder $n) => $n
                    ->whereRaw('lower(nama_lengkap) like ?', [$like])->orWhereRaw('lower(nama_panggilan) like ?', [$like])))
                    ->orWhereHas('authorUser', fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like]));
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
        $query->orderByRaw(
            'CASE WHEN lower('.$grammar->wrap('title->id').') like ? OR lower('.$grammar->wrap('title->en').') like ? THEN 0 ELSE 1 END',
            [$like, $like],
        );

        return match ($type) {
            'news' => $query->orderByNewsDate(),
            'article' => $query->orderByDesc('published_at')->orderByDesc('id'),
            'event' => $query->orderByDesc('start_date')->orderByDesc('id'),
            'video' => $query->orderByDesc('id'),
        };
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
        // Penulis tampil di kartu (member: nama panggilan bila ada)
        $author = fn () => $m->authorMember
            ? ($m->authorMember->nama_panggilan ?: $m->authorMember->nama_lengkap)
            : $m->authorUser?->name;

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
