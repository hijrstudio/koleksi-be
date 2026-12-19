<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Salinan postingan Instagram terbaru (lihat App\Services\Instagram\InstagramFeed). Gambar = salinan di storage kita
 * (untuk video / Reels: gambar sampulnya).
 */
class InstagramPost extends Model
{
    public const DISK = 'public';

    public const DIR = 'instagram';

    protected $fillable = ['ig_id', 'media_type', 'caption', 'permalink', 'image_path', 'posted_at'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn () => Storage::disk(self::DISK)->url($this->image_path));
    }
}
