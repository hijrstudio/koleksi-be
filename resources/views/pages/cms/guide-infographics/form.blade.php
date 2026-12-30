@extends('layouts.app')

@php
    use App\Enums\ContentStatus;
    use App\Http\Requests\Cms\GuideInfographicRequest;
    use App\Models\GuideInfographic;
    use Illuminate\Support\Facades\Storage;

    $isEdit = $infographic->exists;
    $inputClass = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
    $borderClass = fn (string $field) => $errors->has($field) ? 'border-error-500' : 'border-gray-300 dark:border-gray-700';
    $labelClass = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400';
    $currentStatus = old('status', $infographic->status?->value);
    $currentCategory = (int) old('guide_category_id', $infographic->guide_category_id);
    $fileClass = 'focus:border-ring-brand-300 shadow-theme-xs h-11 w-full overflow-hidden rounded-lg border bg-transparent text-sm text-gray-500 transition-colors file:mr-5 file:border-collapse file:cursor-pointer file:rounded-l-lg file:border-0 file:border-r file:border-solid file:border-gray-200 file:bg-gray-50 file:py-3 file:pr-3 file:pl-3.5 file:text-sm file:text-gray-700 placeholder:text-gray-400 hover:file:bg-gray-100 focus:outline-hidden dark:bg-gray-900 dark:text-gray-400 dark:file:border-gray-800 dark:file:bg-white/[0.03] dark:file:text-gray-400';
    $existingGallery = $infographic->galleryPaths();
    $oldRemoved = array_values(array_intersect((array) old('remove_gallery', []), $existingGallery));
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    <form method="POST" enctype="multipart/form-data"
        action="{{ $isEdit ? route('guide-infographics.update', $infographic) : route('guide-infographics.store') }}"
        class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
        @submit="guard($event)"
        x-data="{
            previewUrl: @js($infographic->image_url),
            existingCount: {{ count($existingGallery) }},
            removed: @js($oldRemoved),
            newPreviews: [],
            mainBytes: 0,
            galleryBytes: 0,
            galleryCount: 0,
            max: {{ GuideInfographic::MAX_IMAGES }},
            maxBytes: {{ GuideInfographicRequest::MAX_UPLOAD_TOTAL_MB * 1024 * 1024 }},
            pickMain(event) {
                const file = event.target.files[0];
                this.mainBytes = file ? file.size : 0;
                if (!file) return;
                if (this.previewUrl?.startsWith('blob:')) URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = URL.createObjectURL(file);
            },
            pickGallery(event) {
                this.newPreviews.forEach((url) => URL.revokeObjectURL(url));
                const files = [...event.target.files];
                this.newPreviews = files.map((file) => URL.createObjectURL(file));
                this.galleryBytes = files.reduce((sum, file) => sum + file.size, 0);
                this.galleryCount = files.length;
            },
            get total() {
                return 1 + this.existingCount - this.removed.length + this.galleryCount;
            },
            get summary() {
                return 'Jumlah gambar setelah disimpan: ' + this.total + ' dari maks ' + this.max + '.';
            },
            get problem() {
                if (this.total > this.max) return 'Terlalu banyak gambar: maks ' + this.max + ' gambar per infografis.';
                const mb = (this.mainBytes + this.galleryBytes) / 1024 / 1024;
                if (mb * 1024 * 1024 > this.maxBytes) return 'Total upload ' + mb.toFixed(1) + ' MB melebihi batas {{ GuideInfographicRequest::MAX_UPLOAD_TOTAL_MB }} MB per sekali simpan. Kurangi gambar lalu tambahkan sisanya setelah disimpan.';
                return '';
            },
            guard(event) {
                if (!this.problem) return;
                event.preventDefault();
                this.$refs.gallery.scrollIntoView({ behavior: 'smooth', block: 'center' });
            },
        }">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="grid grid-cols-1 gap-6 px-5 py-6 sm:px-6 lg:grid-cols-5">
            <div class="space-y-6 lg:col-span-3">
                <!-- Kategori -->
                <div>
                    <label for="guide_category_id" class="{{ $labelClass }}">Kategori<span class="text-error-500">*</span></label>
                    <select id="guide_category_id" name="guide_category_id" required
                        class="{{ $inputClass }} select-chevron {{ $borderClass('guide_category_id') }}">
                        <option value="">Pilih kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($currentCategory === $category->id)>
                                {{ $category->name['id'] ?? '-' }}{{ $category->status === ContentStatus::Draft ? ' (draft)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($categories->isEmpty())
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
                            Belum ada kategori. <a href="{{ route('guide-categories.create') }}" class="text-brand-500 hover:underline">Tambah kategori</a> terlebih dahulu.
                        </p>
                    @endif
                    @error('guide_category_id')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Judul ID / EN -->
                @foreach (['id' => 'Indonesia', 'en' => 'English'] as $lang => $langLabel)
                    <div>
                        <label for="title_{{ $lang }}" class="{{ $labelClass }}">
                            Judul ({{ $langLabel }})@if ($lang === 'id')<span class="text-error-500">*</span>@endif
                        </label>
                        <input type="text" id="title_{{ $lang }}" name="title[{{ $lang }}]"
                            maxlength="{{ GuideInfographicRequest::MAX_TITLE_LENGTH }}" @required($lang === 'id')
                            value="{{ old("title.$lang", $infographic->title[$lang] ?? '') }}"
                            placeholder="{{ $lang === 'en' ? 'Kosong = pakai teks Indonesia' : '' }}"
                            class="{{ $inputClass }} {{ $borderClass("title.$lang") }}" />
                        @error("title.$lang")
                            <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <!-- Status -->
                <div>
                    <span class="{{ $labelClass }}">Status<span class="text-error-500">*</span></span>
                    <div class="flex flex-wrap items-center gap-6">
                        @foreach ($statuses as $status)
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-gray-700 dark:text-gray-400">
                                <input type="radio" name="status" value="{{ $status->value }}" @checked($currentStatus === $status->value)
                                    class="accent-brand-500 h-4 w-4" />
                                {{ $status->label() }}
                            </label>
                        @endforeach
                    </div>
                    @error('status')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                @if ($isEdit)
                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                        Dibuat oleh {{ $infographic->creator?->name ?? '-' }} · {{ $infographic->created_at?->format('d M Y H:i') }}<br>
                        Terakhir diubah oleh {{ $infographic->updater?->name ?? '-' }} · {{ $infographic->updated_at?->format('d M Y H:i') }}
                    </p>
                @endif
            </div>

            <!-- Gambar infografis: gambar utama + gambar tambahan (slide di website) -->
            <div class="space-y-6 lg:col-span-2">
                <!-- Gambar utama -->
                <div>
                    <label for="image" class="{{ $labelClass }}">
                        Gambar utama
                        @unless ($isEdit)
                            <span class="text-error-500">*</span>
                        @endunless
                    </label>
                    <div x-show="previewUrl" class="mb-3 max-h-[28rem] overflow-y-auto rounded-xl border border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-gray-900">
                        <img :src="previewUrl" alt="Preview infografis" class="w-full" />
                    </div>
                    <input type="file" id="image" name="image" @change="pickMain" @required(! $isEdit)
                        accept="{{ implode(',', GuideInfographicRequest::IMAGE_MIMES) }}"
                        class="{{ $fileClass }} {{ $borderClass('image') }}" />
                    <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
                        Sampul di daftar infografis sekaligus slide pertama di popup.
                        JPG, PNG, WEBP (maks {{ GuideInfographicRequest::MAX_IMAGE_KB / 1024 }} MB,
                        sisi terpanjang maks {{ number_format(GuideInfographicRequest::MAX_IMAGE_DIMENSION, 0, ',', '.') }} px).
                        @if ($isEdit)
                            Kosongkan jika tidak ingin mengganti gambar.
                        @endif
                    </p>
                    @error('image')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Gambar tambahan -->
                <div>
                    <span class="{{ $labelClass }}">Gambar tambahan (opsional)</span>

                    @if ($existingGallery)
                        <div class="mb-3 grid grid-cols-3 gap-3">
                            @foreach ($existingGallery as $index => $path)
                                <label class="group relative block cursor-pointer" title="Klik untuk menandai hapus">
                                    <input type="checkbox" name="remove_gallery[]" value="{{ $path }}" class="peer sr-only"
                                        x-model="removed" @checked(in_array($path, $oldRemoved, true)) />
                                    <div class="aspect-[3/4] overflow-hidden rounded-lg border border-gray-200 bg-gray-50 transition peer-checked:opacity-30 dark:border-gray-800 dark:bg-gray-900">
                                        <img src="{{ Storage::disk(GuideInfographic::DISK)->url($path) }}" alt="Gambar {{ $index + 2 }}" class="h-full w-full object-cover object-top" loading="lazy" />
                                    </div>
                                    <span class="absolute top-1.5 left-1.5 rounded bg-black/60 px-1.5 py-0.5 text-[11px] text-white">{{ $index + 2 }}</span>
                                    <span class="bg-error-500 absolute right-1.5 bottom-1.5 hidden rounded px-1.5 py-0.5 text-[11px] text-white peer-checked:inline">Dihapus</span>
                                    <span class="absolute right-1.5 bottom-1.5 rounded bg-white/90 px-1.5 py-0.5 text-[11px] text-gray-700 peer-checked:hidden dark:bg-gray-800 dark:text-gray-300">Hapus</span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    <template x-if="newPreviews.length">
                        <div class="mb-3 grid grid-cols-3 gap-3">
                            <template x-for="(url, i) in newPreviews" :key="url">
                                <div class="relative">
                                    <div class="aspect-[3/4] overflow-hidden rounded-lg border border-dashed border-brand-300 bg-gray-50 dark:bg-gray-900">
                                        <img :src="url" alt="" class="h-full w-full object-cover object-top" />
                                    </div>
                                    <span class="bg-brand-500 absolute top-1.5 left-1.5 rounded px-1.5 py-0.5 text-[11px] text-white">Baru</span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <input type="file" id="gallery" name="gallery[]" multiple @change="pickGallery" x-ref="gallery"
                        accept="{{ implode(',', GuideInfographicRequest::IMAGE_MIMES) }}"
                        class="{{ $fileClass }} {{ $borderClass('gallery') }}" />
                    <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
                        Bisa pilih beberapa gambar sekaligus; urutan slide mengikuti urutan file. Gambar baru ditambahkan
                        setelah gambar yang sudah ada. Maks {{ GuideInfographic::MAX_IMAGES }} gambar per infografis, total
                        upload per sekali simpan maks {{ GuideInfographicRequest::MAX_UPLOAD_TOTAL_MB }} MB (jika lebih,
                        simpan bertahap). Klik gambar yang sudah ada untuk menandai hapus.
                    </p>
                    <p class="mt-1.5 text-theme-xs text-gray-600 dark:text-gray-300" x-text="summary"></p>
                    <p x-show="problem" x-text="problem" class="text-error-500 mt-1.5 text-theme-xs"></p>
                    @error('gallery')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                    @foreach ($errors->get('gallery.*') as $messages)
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $messages[0] }}</p>
                    @endforeach
                    @error('remove_gallery.*')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
            <a href="{{ route('guide-infographics.index') }}"
                class="shadow-theme-xs inline-flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]">
                Batal
            </a>
            <button type="submit"
                class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center justify-center rounded-lg px-5 text-sm font-medium text-white transition">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
            </button>
        </div>
    </form>
@endsection
