<?php

namespace App\Http\Requests\Cms;

use App\Enums\ContentStatus;
use App\Models\GuideInfographic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuideInfographicRequest extends FormRequest
{
    public const MAX_TITLE_LENGTH = 255;

    /** Infografis biasanya gambar panjang & detail, jadi batasnya lebih besar dari gambar biasa */
    public const MAX_IMAGE_KB = 10 * 1024;

    public const MAX_IMAGE_DIMENSION = 10_000;

    /** SVG sengaja tidak diizinkan (bisa berisi script / XSS) */
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** Total upload per sekali simpan (post_max_size server 25 MB, disisakan ruang untuk field lain). */
    public const MAX_UPLOAD_TOTAL_MB = 24;

    public function authorize(): bool
    {
        $infographic = $this->infographic();

        return $infographic
            ? $this->user()->can('update', $infographic)
            : $this->user()->can('create', GuideInfographic::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'guide_category_id' => ['required', 'integer', Rule::exists('guide_categories', 'id')],
            // Bahasa Indonesia wajib; EN boleh kosong (fallback ke ID di website)
            'title' => ['required', 'array:id,en'],
            'title.id' => ['required', 'string', 'max:'.self::MAX_TITLE_LENGTH],
            'title.en' => ['nullable', 'string', 'max:'.self::MAX_TITLE_LENGTH],
            // Wajib saat create; saat edit kosong = gambar lama dipertahankan
            'image' => [
                $this->infographic() ? 'nullable' : 'required',
                'file',
                'mimetypes:'.implode(',', self::IMAGE_MIMES),
                'extensions:'.implode(',', self::IMAGE_EXTENSIONS),
                'max:'.self::MAX_IMAGE_KB,
                'dimensions:max_width='.self::MAX_IMAGE_DIMENSION.',max_height='.self::MAX_IMAGE_DIMENSION,
            ],
            // Gambar tambahan (slide berikutnya), ditambahkan di belakang gambar tambahan yang sudah ada
            'gallery' => ['nullable', 'array', 'max:'.(GuideInfographic::MAX_IMAGES - 1)],
            'gallery.*' => $this->imageRules(),
            // Hanya path milik infografis ini yang boleh dihapus
            'remove_gallery' => ['nullable', 'array'],
            'remove_gallery.*' => ['string', Rule::in($this->infographic()?->galleryPaths() ?? [])],
            'status' => ['required', Rule::enum(ContentStatus::class)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (count($this->galleryPathsToKeep()) + count($this->file('gallery', [])) > GuideInfographic::MAX_IMAGES - 1) {
                    $validator->errors()->add('gallery', 'Maksimal '.GuideInfographic::MAX_IMAGES.' gambar per infografis (1 gambar utama + '.(GuideInfographic::MAX_IMAGES - 1).' gambar tambahan).');
                }
            },
        ];
    }

    /**
     * Gambar tambahan lama yang dipertahankan (urutan tetap).
     *
     * @return list<string>
     */
    public function galleryPathsToKeep(): array
    {
        $remove = array_filter((array) $this->input('remove_gallery', []), 'is_string');

        return array_values(array_diff($this->infographic()?->galleryPaths() ?? [], $remove));
    }

    /**
     * @return list<string>
     */
    private function imageRules(): array
    {
        return [
            'file',
            'mimetypes:'.implode(',', self::IMAGE_MIMES),
            'extensions:'.implode(',', self::IMAGE_EXTENSIONS),
            'max:'.self::MAX_IMAGE_KB,
            'dimensions:max_width='.self::MAX_IMAGE_DIMENSION.',max_height='.self::MAX_IMAGE_DIMENSION,
        ];
    }

    /**
     * Data infografis siap simpan (tanpa gambar).
     *
     * @return array<string, mixed>
     */
    public function infographicData(): array
    {
        return [
            'guide_category_id' => (int) $this->validated('guide_category_id'),
            'title' => [
                'id' => trim($this->validated('title.id')),
                'en' => filled($this->validated('title.en')) ? trim($this->validated('title.en')) : null,
            ],
            'status' => $this->validated('status'),
        ];
    }

    public function attributes(): array
    {
        return [
            'guide_category_id' => 'kategori',
            'title.id' => 'judul (ID)',
            'title.en' => 'judul (EN)',
            'image' => 'gambar utama',
            'gallery' => 'gambar tambahan',
            'gallery.*' => 'gambar tambahan',
            'status' => 'status',
        ];
    }

    private function infographic(): ?GuideInfographic
    {
        $infographic = $this->route('guide_infographic');

        return $infographic instanceof GuideInfographic ? $infographic : null;
    }
}
