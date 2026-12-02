<?php

namespace App\Models\Concerns;

use App\Support\Text;

/**
 * Judul dua bahasa (title: {id, en}) dirapikan setiap disimpan: spasi ganda / tak terlihat → satu spasi.
 * Tanpa ini judul yang tersimpan "Raksasa:  Cerita" tidak ditemukan saat dicari "Raksasa: Cerita".
 */
trait NormalizesTitle
{
    public static function bootNormalizesTitle(): void
    {
        static::saving(function ($model) {
            $title = $model->getAttribute('title');
            if (is_array($title)) {
                $model->setAttribute('title', array_map(fn ($v) => is_string($v) ? Text::squish($v) : $v, $title));
            }
        });
    }
}
