<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Models\Concerns\NormalizesTitle;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Web Playbook (Panduan Praktis): dokumen PDF dengan cover, bilingual: cover_image / file_pdf (ID, wajib) dan
 * cover_image_en / file_pdf_en (EN, opsional — kosong = versi EN memakai file ID).
 *
 * Cover di disk public (tampil di kartu). PDF di disk private: tidak punya URL publik, hanya dikirim lewat API —
 * dilihat siapa saja (Api\GuidePlaybookController::file), diunduh hanya member login (Api\Member\PlaybookController).
 */
class GuidePlaybook extends Model
{
    use HasFactory, NormalizesTitle, TracksAuthor;

    public const COVER_DISK = 'public';

    public const PDF_DISK = 'local';

    public const DIRECTORY = 'guide-playbooks';

    /**
     * created_by / updated_by sengaja tidak fillable: diisi otomatis oleh TracksAuthor.
     *
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'cover_image',
        'cover_image_en',
        'file_pdf',
        'file_pdf_en',
        'status',
    ];

    /** Kolom file → disk penyimpanannya. */
    public const FILE_DISKS = [
        'cover_image' => self::COVER_DISK,
        'cover_image_en' => self::COVER_DISK,
        'file_pdf' => self::PDF_DISK,
        'file_pdf_en' => self::PDF_DISK,
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['cover_url'];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'status' => ContentStatus::class,
        ];
    }

    protected function coverUrl(): Attribute
    {
        return Attribute::get(fn () => $this->coverUrlFor('id'));
    }

    /** URL cover untuk bahasa ini; EN kosong → cover ID. */
    public function coverUrlFor(string $locale): ?string
    {
        $path = ($locale === 'en' ? $this->cover_image_en : null) ?: $this->cover_image;

        return $path ? Storage::disk(self::COVER_DISK)->url($path) : null;
    }

    /** Path PDF untuk bahasa ini; EN kosong → PDF ID. */
    public function pdfPathFor(string $locale): ?string
    {
        return ($locale === 'en' ? $this->file_pdf_en : null) ?: $this->file_pdf;
    }

    /**
     * Title sesuai locale, fallback ke bahasa Indonesia.
     */
    public function titleFor(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return ($this->title[$locale] ?? null) ?: ($this->title['id'] ?? '');
    }

    /** Nama file saat diunduh / ditampilkan, dari judul bahasa itu (EN tanpa judul → judul ID). */
    public function downloadName(string $locale = 'id'): string
    {
        $slug = str($this->titleFor($locale))->slug()->limit(80, '')->toString();

        return ($slug ?: 'playbook-'.$this->id).($locale === 'en' && $this->file_pdf_en ? '-en' : '').'.pdf';
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', ContentStatus::Published);
    }

    /**
     * Cari di title ID & EN.
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('title->id', 'like', $like)
                ->orWhere('title->en', 'like', $like);
        });
    }
}
