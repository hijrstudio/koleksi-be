<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Instagram\InstagramFeed;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/instagram-posts — postingan Instagram terbaru untuk beranda (maks 6, dari cache).
 * Kosong = belum terhubung / belum sinkron → website memakai gambar cadangannya.
 */
class InstagramPostController extends Controller
{
    public function __invoke(InstagramFeed $feed): JsonResponse
    {
        return response()->json(['data' => $feed->publicPosts()]);
    }
}
