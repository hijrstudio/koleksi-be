<?php

namespace App\Http\Controllers\Cms;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\GuidePlaybookRequest;
use App\Models\GuidePlaybook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class GuidePlaybookController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', GuidePlaybook::class);

        $status = ContentStatus::tryFrom((string) $request->query('status'));

        $playbooks = GuidePlaybook::query()
            ->with('updater:id,name')
            ->search($request->string('search')->trim()->toString())
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('pages.cms.guide-playbooks.index', [
            'title' => 'Web Playbook',
            'playbooks' => $playbooks,
            'statuses' => ContentStatus::cases(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', GuidePlaybook::class);

        return $this->form(new GuidePlaybook(['status' => ContentStatus::Draft]));
    }

    public function store(GuidePlaybookRequest $request): RedirectResponse
    {
        $this->save($request, new GuidePlaybook);

        return redirect()->route('guide-playbooks.index')->with('success', 'Web Playbook berhasil ditambahkan.');
    }

    public function edit(GuidePlaybook $guidePlaybook): View
    {
        Gate::authorize('update', $guidePlaybook);

        return $this->form($guidePlaybook);
    }

    public function update(GuidePlaybookRequest $request, GuidePlaybook $guidePlaybook): RedirectResponse
    {
        $this->save($request, $guidePlaybook);

        return redirect()->route('guide-playbooks.index')->with('success', 'Web Playbook berhasil diperbarui.');
    }

    public function destroy(GuidePlaybook $guidePlaybook): RedirectResponse
    {
        Gate::authorize('delete', $guidePlaybook);

        $files = $guidePlaybook->only(array_keys(GuidePlaybook::FILE_DISKS));
        $guidePlaybook->delete();
        $this->deleteFiles($files);

        return redirect()->route('guide-playbooks.index')->with('success', 'Web Playbook berhasil dihapus.');
    }

    /** Pratinjau PDF untuk admin (PDF ada di disk private, tidak punya URL publik). ?lang=en → PDF EN. */
    public function pdf(Request $request, GuidePlaybook $guidePlaybook): StreamedResponse
    {
        Gate::authorize('viewAny', GuidePlaybook::class);
        $lang = $request->query('lang') === 'en' && $guidePlaybook->file_pdf_en ? 'en' : 'id';

        return Storage::disk(GuidePlaybook::PDF_DISK)->response(
            $guidePlaybook->pdfPathFor($lang),
            $guidePlaybook->downloadName($lang),
            ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    private function save(GuidePlaybookRequest $request, GuidePlaybook $playbook): void
    {
        $directory = GuidePlaybook::DIRECTORY.'/'.now()->format('Y/m');
        $old = $playbook->only(array_keys(GuidePlaybook::FILE_DISKS));

        // File baru disimpan dulu; kalau penyimpanan data gagal, file baru dihapus lagi
        $new = [];
        foreach (GuidePlaybook::FILE_DISKS as $column => $disk) {
            $new[$column] = $request->hasFile($column) ? $request->file($column)->store($directory, $disk) : null;
        }
        // Versi EN dihapus (website EN kembali memakai file ID) — kecuali sekaligus diganti file baru
        $removed = array_filter(
            ['cover_image_en' => $request->boolean('remove_cover_image_en'), 'file_pdf_en' => $request->boolean('remove_file_pdf_en')],
            fn (bool $remove, string $column) => $remove && ! $new[$column],
            ARRAY_FILTER_USE_BOTH,
        );

        try {
            DB::transaction(function () use ($request, $playbook, $new, $removed) {
                $playbook->fill($request->playbookData());

                foreach (array_filter($new) as $column => $path) {
                    $playbook->{$column} = $path;
                }
                foreach (array_keys($removed) as $column) {
                    $playbook->{$column} = null;
                }

                $playbook->save();
            });
        } catch (Throwable $e) {
            $this->deleteFiles($new);

            throw $e;
        }

        // File lama baru dihapus setelah data baru tersimpan (diganti atau dihapus)
        $this->deleteFiles(array_filter($old, fn ($path, $column) => $path && ($new[$column] || isset($removed[$column])), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  array<string, string|null>  $paths  kolom => path
     */
    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $column => $path) {
            if (filled($path) && isset(GuidePlaybook::FILE_DISKS[$column])) {
                Storage::disk(GuidePlaybook::FILE_DISKS[$column])->delete($path);
            }
        }
    }

    private function form(GuidePlaybook $playbook): View
    {
        return view('pages.cms.guide-playbooks.form', [
            'title' => $playbook->exists ? 'Edit Web Playbook' : 'Tambah Web Playbook',
            'playbook' => $playbook->loadMissing(['creator:id,name', 'updater:id,name']),
            'statuses' => ContentStatus::cases(),
        ]);
    }
}
