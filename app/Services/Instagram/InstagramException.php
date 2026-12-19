<?php

namespace App\Services\Instagram;

use RuntimeException;

/** Gagal bicara dengan Instagram. Pesannya aman ditampilkan di CMS (tidak memuat token). */
class InstagramException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $tokenInvalid = false)
    {
        parent::__construct($message);
    }
}
