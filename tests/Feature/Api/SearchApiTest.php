<?php

use App\Enums\ContentStatus;
use App\Enums\NewsCategory;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\GuideArticle;
use App\Models\GuideCategory;
use App\Models\GuideVideo;
use App\Models\Member;
use App\Models\News;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config(['services.frontend.api_token' => 'test-token']);
    $guides = GuideCategory::factory()->published()->create(['name' => ['id' => 'Baterai', 'en' => 'Battery']]);
    $events = EventCategory::factory()->published()->create();

    $this->news = News::factory()->published()->create(['title' => ['id' => 'Harga Baterai Turun', 'en' => 'Battery prices fall'], 'published_at' => now()]);
    News::factory()->create(['title' => ['id' => 'Draft baterai rahasia', 'en' => 'Draft']]);   // draft: tidak tampil
    $this->article = GuideArticle::factory()->published()->for($guides, 'category')
        ->create(['title' => ['id' => 'Merawat BATERAI mobil listrik', 'en' => 'Battery care'], 'published_at' => now()]);
    GuideArticle::factory()->published()->for(GuideCategory::factory()->create(), 'category')   // kategori draft
        ->create(['title' => ['id' => 'Baterai di kategori tersembunyi', 'en' => 'Hidden']]);
    $this->event = Event::factory()->published()->for($events, 'category')
        ->create(['title' => ['id' => 'Workshop baterai', 'en' => 'Battery workshop'], 'location' => 'Jakarta']);
    $this->video = GuideVideo::factory()->published()->for($guides, 'category')
        ->create(['title' => ['id' => 'Video tes baterai', 'en' => 'Battery test video'], 'youtube_id' => 'dQw4w9WgXcQ']);
});

function search(array $query)
{
    return test()->withToken('test-token')->getJson(route('api.v1.search', $query));
}

test('search needs the frontend token and a keyword of at least 2 characters', function () {
    $this->getJson(route('api.v1.search', ['q' => 'baterai']))->assertUnauthorized();
    search(['q' => 'b'])->assertUnprocessable();
    search(['q' => str_repeat('a', 101)])->assertUnprocessable();
    search(['q' => 'baterai', 'type' => 'members'])->assertUnprocessable();
});

test('the overview finds visible content of every type, case-insensitively, with totals', function () {
    $res = search(['q' => 'baterai'])->assertOk()
        ->assertJsonPath('total', 4)
        ->assertJsonPath('data.0.type', 'news')
        ->assertJsonPath('data.0.total', 1)
        ->assertJsonPath('data.0.items.0.slug', $this->news->slug)
        ->assertJsonPath('data.1.items.0.title', 'Merawat BATERAI mobil listrik')
        ->assertJsonPath('data.1.items.0.meta', 'Baterai')
        ->assertJsonPath('data.2.items.0.meta', 'Jakarta')
        ->assertJsonPath('data.3.items.0.url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');

    expect($res->getContent())->not->toContain('rahasia', 'tersembunyi');

    // Bahasa Inggris: judul EN, dan kata kunci EN juga ditemukan
    search(['q' => 'battery', 'lang' => 'en'])->assertJsonPath('total', 4)->assertJsonPath('data.0.items.0.title', 'Battery prices fall');
});

test('one type is paginated', function () {
    foreach (range(1, 13) as $i) {
        News::factory()->published()->create(['title' => ['id' => "Mobil listrik ke-$i", 'en' => "EV $i"], 'published_at' => now()->subDays($i)]);
    }

    search(['q' => 'mobil listrik', 'type' => 'news'])->assertOk()
        ->assertJsonCount(12, 'data')
        ->assertJsonPath('meta.total', 13)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('data.0.title', 'Mobil listrik ke-1');
    search(['q' => 'mobil listrik', 'type' => 'news', 'page' => 2])->assertJsonCount(1, 'data');
});

test('wildcards in the keyword are treated as text', function () {
    search(['q' => '%%'])->assertOk()->assertJsonPath('total', 0);
    search(['q' => '__'])->assertOk()->assertJsonPath('total', 0);
});

test('unpublishing content removes it from new searches', function () {
    $this->news->update(['status' => ContentStatus::Draft]);
    search(['q' => 'harga baterai', 'type' => 'news'])->assertJsonPath('meta.total', 0);
});

test('news and articles are found by member author name; admin authors show as KOLEKSI and are not searchable by account name', function () {
    $writer = Member::factory()->create(['no_lambung' => 9, 'nama_lengkap' => 'Raden Wijaya Kusuma', 'nama_panggilan' => 'Raden']);
    $news = News::factory()->byMember($writer)->published()->create([
        'category' => NewsCategory::Coverage,   // bukan Berita EV (penulisnya = penulis di media sumber)
        'title' => ['id' => 'Tur mobil listrik Bali', 'en' => 'Bali EV tour'], 'published_at' => now(),
    ]);
    $admin = User::factory()->create(['name' => 'Redaksi Koleksi']);
    $article = GuideArticle::factory()->published()->for(GuideCategory::factory()->published()->create(), 'category')
        ->create(['title' => ['id' => 'Tips charging', 'en' => 'Charging tips'], 'published_at' => now()]);
    $article->setAuthorUser($admin->id)->save();

    search(['q' => 'kusuma'])->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.items.0.slug', $news->slug)
        ->assertJsonPath('data.0.items.0.author', 'Raden Wijaya Kusuma (KOLEKSI 9)');
    // Nama akun admin tidak tampil & tidak bisa dicari; penulisnya tampil "KOLEKSI"
    search(['q' => 'redaksi', 'type' => 'article'])->assertOk()->assertJsonPath('meta.total', 0);
    search(['q' => 'charging tips', 'type' => 'article'])->assertOk()
        ->assertJsonPath('data.0.slug', $article->slug)
        ->assertJsonPath('data.0.author', 'KOLEKSI');
});

test('content is searched too, with a snippet around the keyword, and title matches come first', function () {
    $inBody = GuideArticle::factory()->published()->for(GuideCategory::factory()->published()->create(), 'category')->create([
        'title' => ['id' => 'Panduan perawatan rutin', 'en' => 'Routine care'],
        'content' => ['id' => '<p>'.str_repeat('Kalimat pembuka yang panjang. ', 12).'Gunakan <strong>regenerative braking</strong> &amp; hemat.</p>', 'en' => '<p>Use regenerative braking.</p>'],
        'published_at' => now()->subDay(),
    ]);

    search(['q' => 'regenerative', 'type' => 'article'])->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.slug', $inBody->slug)
        ->assertJsonPath('data.0.excerpt', fn (string $e) => str_contains($e, 'regenerative braking & hemat') && ! str_contains($e, '<'));

    // Judul yang cocok di atas isi yang cocok (walau lebih lama). Hasil per kata kunci di-cache 2 menit.
    Cache::flush();
    GuideArticle::factory()->published()->for(GuideCategory::factory()->published()->create(), 'category')
        ->create(['title' => ['id' => 'Regenerative braking dijelaskan', 'en' => 'Regen explained'], 'published_at' => now()->subYear()]);
    search(['q' => 'regenerative', 'type' => 'article'])->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.title', 'Regenerative braking dijelaskan');

    // Kata kunci 2 huruf tidak mencari di isi (terlalu umum)
    search(['q' => 'ga', 'type' => 'article'])->assertJsonPath('meta.total', 0);
});

test('events are found by description and location', function () {
    search(['q' => 'jakarta', 'type' => 'event'])->assertOk()->assertJsonPath('meta.total', 1);
    $this->event->update(['description' => ['id' => '<p>Diskusi seputar SPKLU ultra cepat.</p>', 'en' => '<p>Ultra fast chargers.</p>']]);
    search(['q' => 'ultra cepat', 'type' => 'event'])->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.excerpt', 'Diskusi seputar SPKLU ultra cepat.');
});

test('a full title is found even if stored with double or invisible spaces, or typed with other punctuation', function () {
    $article = GuideArticle::factory()->published()->for(GuideCategory::factory()->published()->create(), 'category')
        ->create(['title' => ['id' => 'Placeholder', 'en' => 'Placeholder'], 'published_at' => now()]);
    // Data lama (sebelum judul dirapikan otomatis): dua spasi & non-breaking space
    DB::table('guide_articles')->where('id', $article->id)->update(['title' => json_encode([
        'id' => "Mobil Listrik sebagai Power Bank Raksasa:  Cerita V2L,\u{00A0}Camping, dan Listrik Cadangan di Rumah",
        'en' => 'EV as a giant power bank',
    ])]);

    foreach ([
        'Mobil Listrik sebagai Power Bank Raksasa: Cerita V2L, Camping, dan Listrik Cadangan di Rumah',
        'Power Bank Raksasa - Cerita V2L Camping',
        "Mobil  Listrik\u{00A0}sebagai Power Bank",
    ] as $q) {
        Cache::flush();
        search(['q' => $q, 'type' => 'article'])->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', $article->slug);
    }

    // Semua kata harus ada di judul: kata yang tidak ada → tidak ketemu
    Cache::flush();
    search(['q' => 'Power Bank Raksasa Motor', 'type' => 'article'])->assertJsonPath('meta.total', 0);
});

test('titles are squished when saved and the migration cleans stored ones', function () {
    $news = News::factory()->published()->create(['title' => ['id' => "  Judul\u{00A0}dengan   spasi\u{200B} ganda ", 'en' => "Title\twith  spaces"]]);
    expect($news->fresh()->title)->toBe(['id' => 'Judul dengan spasi ganda', 'en' => 'Title with spaces']);

    DB::table('news')->where('id', $news->id)->update(['title' => json_encode(['id' => 'A  B', 'en' => 'C'])]);
    $migration = require database_path('migrations/2026_12_02_090000_squish_content_titles.php');
    $migration->up();
    expect($news->fresh()->title)->toBe(['id' => 'A B', 'en' => 'C']);
});
