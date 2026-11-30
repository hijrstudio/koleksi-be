<?php

namespace App\Support;

use App\Models\Member;

/**
 * Nama penulis konten (berita, artikel) yang tampil di website.
 *   member : "Nama Lengkap (KOLEKSI 104)"
 *   admin  : selalu "KOLEKSI" — nama akun admin CMS tidak ditampilkan ke publik
 * CMS tetap menampilkan nama akun admin aslinya (HasAuthor::authorName).
 */
final class AuthorLabel
{
    public const ADMIN = 'KOLEKSI';

    public static function forMember(?Member $member): ?string
    {
        return $member ? "{$member->nama_lengkap} (KOLEKSI {$member->no_lambung})" : null;
    }

    /** @param  object{author_member_id: ?int, authorMember: ?Member}  $content */
    public static function for(object $content): ?string
    {
        return $content->author_member_id !== null ? self::forMember($content->authorMember) : self::ADMIN;
    }
}
