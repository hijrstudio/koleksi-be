<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\GuidePlaybookIndexRequest;
use App\Http\Resources\GuidePlaybookCardResource;
use App\Models\GuidePlaybook;
use App\Support\JsonSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Web Playbook untuk website. Hanya playbook published.
 */
class GuidePlaybookController extends Controller
{
    /**
     * List playbook terbaru dengan pencarian judul (ID/EN). Paginasi bernomor: query data + COUNT = 2 query.
     */
    public function index(GuidePlaybookIndexRequest $request): JsonResponse
    {
        $search = trim((string) $request->validated('search'));

        $playbooks = GuidePlaybook::query()
            ->select(['id', 'title', 'cover_image', 'cover_image_en', 'file_pdf_en', 'created_at', 'updated_at'])
            ->published()
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $q) => JsonSearch::orWhereLike($q, ['title->id', 'title->en'], $search)
            ))
            ->latest('created_at')
            ->latest('id')
            ->paginate($request->perPage());

        return response()->json([
            'data' => GuidePlaybookCardResource::collection($playbooks->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $playbooks->currentPage(),
                'last_page' => $playbooks->lastPage(),
                'per_page' => $playbooks->perPage(),
                'total' => $playbooks->total(),
            ],
        ]);
    }

    /**
     * Isi PDF untuk dibaca di popup website (siapa saja, termasuk tamu). Dikirim `inline`: FE merender
     * per halaman ke canvas tanpa tombol unduh; unduhan resmi hanya lewat Api\Member\PlaybookController.
     */
    public function file(Request $request, int $playbook): StreamedResponse
    {
        return self::pdfResponse(GuidePlaybook::query()->published()->findOrFail($playbook), 'inline', self::lang($request));
    }

    /** ?lang=en → PDF versi Inggris (kalau tidak ada: PDF Bahasa Indonesia). */
    public static function lang(Request $request): string
    {
        return $request->query('lang') === 'en' ? 'en' : 'id';
    }

    public static function pdfResponse(GuidePlaybook $playbook, string $disposition, string $lang = 'id'): StreamedResponse
    {
        $path = $playbook->pdfPathFor($lang);
        abort_unless($path && Storage::disk(GuidePlaybook::PDF_DISK)->exists($path), 404);

        return Storage::disk(GuidePlaybook::PDF_DISK)->response(
            $path,
            $playbook->downloadName($lang),
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ],
            $disposition,
        );
    }
}
