<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegalPage;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/legal-pages/{slug} — isi halaman Syarat & Ketentuan / Kebijakan Privasi.
 * HTML sudah disanitasi saat disimpan di CMS. content.en null → website memakai versi Indonesia.
 */
class LegalPageController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        abort_unless(array_key_exists($slug, LegalPage::PAGES), 404);

        $page = LegalPage::query()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => [
            'slug' => $page->slug,
            'title' => ['id' => $page->title('id'), 'en' => $page->title('en')],
            'content' => ['id' => $page->content_id, 'en' => $page->content_en],
            // Tanggal "terakhir diperbarui" hanya berarti setelah isinya pernah disimpan
            'updated_at' => $page->content_id ? $page->updated_at?->toIso8601String() : null,
        ]]);
    }
}
