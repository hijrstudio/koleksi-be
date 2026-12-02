<?php

namespace App\Support;

final class Text
{
    /**
     * Rapikan spasi teks satu baris (judul, kata kunci): spasi ganda, tab, baris baru, dan spasi "tak terlihat"
     * (non-breaking space dari copy-paste Word / web) jadi satu spasi; karakter lebar-nol dibuang.
     * Browser menampilkan spasi ganda sebagai satu, jadi judul yang menyimpannya tidak bisa ditemukan dengan
     * mengetik judul persis seperti yang terlihat.
     */
    public static function squish(string $value): string
    {
        $value = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $value) ?? $value;

        return trim(preg_replace('/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+/u', ' ', $value) ?? $value);
    }

    /**
     * Kata-kata pencarian (huruf / angka, >= 2 karakter, tanpa duplikat), maksimal $limit kata.
     * "Raksasa:  Cerita V2L," → ["raksasa", "cerita", "v2l"]
     *
     * @return list<string>
     */
    public static function searchWords(string $value, int $limit = 12): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_filter($words, fn (string $w) => mb_strlen($w) >= 2))), 0, $limit);
    }
}
