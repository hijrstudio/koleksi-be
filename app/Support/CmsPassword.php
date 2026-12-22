<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Aturan kata sandi user CMS (dibuat admin maupun diganti sendiri). */
final class CmsPassword
{
    public const MIN = 10;

    /** bcrypt hanya membaca 72 byte pertama */
    public const MAX = 72;

    /**
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return [Password::min(self::MIN)->letters()->mixedCase()->numbers(), 'max:'.self::MAX];
    }

    public const HINT = 'Minimal 10 karakter, kombinasi huruf besar, huruf kecil, dan angka.';
}
