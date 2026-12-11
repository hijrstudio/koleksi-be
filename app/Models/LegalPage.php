<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Halaman legal website: satu baris per halaman (slug tetap, dibuat migration), isi rich text ID + EN.
 * Diedit di CMS → Konten Website; dibaca website lewat GET /api/v1/legal-pages/{slug}.
 */
class LegalPage extends Model
{
    /** slug → judul (Indonesia, English). Slug = path halaman di website. */
    public const PAGES = [
        'syarat-ketentuan' => ['id' => 'Syarat & Ketentuan', 'en' => 'Terms & Conditions'],
        'kebijakan-privasi' => ['id' => 'Kebijakan Privasi', 'en' => 'Privacy Policy'],
    ];

    /** Batas panjang HTML per bahasa setelah disanitasi. */
    public const MAX_CONTENT_LENGTH = 150_000;

    protected $fillable = ['content_id', 'content_en', 'updated_by'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function title(string $locale = 'id'): string
    {
        return self::PAGES[$this->slug][$locale] ?? self::PAGES[$this->slug]['id'] ?? $this->slug;
    }
}
