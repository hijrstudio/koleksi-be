<?php

namespace App\Http\Resources\Concerns;

use App\Support\AuthorLabel;

/**
 * Nama penulis konten (model dengan trait HasAuthor) untuk website.
 * Relasi authorMember & authorUser harus sudah di-eager load oleh pemanggil (hindari N+1).
 */
trait FormatsAuthor
{
    /** "Nama Lengkap (KOLEKSI 104)" untuk member, "KOLEKSI" untuk admin CMS (lihat AuthorLabel). */
    protected function authorLabel(): ?string
    {
        return AuthorLabel::for($this->resource);
    }

    protected function authorLoaded(): bool
    {
        return $this->resource->relationLoaded('authorMember') && $this->resource->relationLoaded('authorUser');
    }
}
