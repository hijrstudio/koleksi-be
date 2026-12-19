<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Postingan Instagram terbaru untuk beranda website (diisi App\Services\Instagram\InstagramFeed tiap jam).
 * Gambar disalin ke storage kita: URL gambar dari Instagram kedaluwarsa dalam beberapa hari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_posts', function (Blueprint $t) {
            $t->id();
            $t->string('ig_id', 64)->unique();
            $t->string('media_type', 20);
            $t->text('caption')->nullable();
            $t->string('permalink', 500);
            $t->string('image_path');
            $t->timestamp('posted_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_posts');
    }
};
