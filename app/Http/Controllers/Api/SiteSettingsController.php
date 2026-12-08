<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SiteContact;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/site-settings — kontak & sosial media untuk footer website. Dibaca dari cache settings
 * (dibuang otomatis saat disimpan di CMS), jadi tidak menambah beban database.
 */
class SiteSettingsController extends Controller
{
    public function __invoke(SiteContact $contact): JsonResponse
    {
        return response()->json(['data' => ['contact' => $contact->publicPayload()]]);
    }
}
