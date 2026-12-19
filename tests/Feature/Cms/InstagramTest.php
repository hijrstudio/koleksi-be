<?php

use App\Models\InstagramPost;
use App\Models\Setting;
use App\Models\User;
use App\Services\Instagram\InstagramFeed;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const IG_TOKEN = 'IGAAtesttoken1234567890abcdefXYZ';

beforeEach(function () {
    Cache::flush();
    Storage::fake('public');
    Carbon::setTestNow('2026-12-19 10:00:00');
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->igFaked = false;
    $this->igMedia = [];
    $this->igError = null;
});

function igMedia(string $id, array $overrides = []): array
{
    return $overrides + [
        'id' => $id,
        'caption' => "Postingan {$id}",
        'media_type' => 'IMAGE',
        'media_url' => "https://scontent.cdninstagram.com/v/{$id}.jpg",
        'permalink' => "https://www.instagram.com/p/{$id}/",
        'timestamp' => '2026-12-1'.substr($id, -1).'T03:00:00+0000',
    ];
}

/**
 * Satu Http::fake untuk seluruh tes (fake kedua tidak menimpa yang pertama): jawaban Graph API dibaca dari
 * test()->igMedia / test()->igError, jadi bisa diganti di tengah tes.
 */
function fakeInstagram(array $media): void
{
    test()->igMedia = $media;
    test()->igError = null;
    if (test()->igFaked) {
        return;
    }
    test()->igFaked = true;

    Http::fake(function ($request) {
        $url = $request->url();
        if (str_contains($url, 'cdninstagram.com/')) {
            return Http::response('fake-jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']);
        }
        if (! str_contains($url, 'graph.instagram.com/')) {
            return Http::response('nope', 404);
        }
        if (test()->igError) {
            return Http::response(['error' => test()->igError], 400);
        }

        return match (true) {
            str_contains($url, '/me/media') => Http::response(['data' => test()->igMedia]),
            str_contains($url, '/refresh_access_token') => Http::response(['access_token' => 'IGAArefreshedtoken0987654321', 'token_type' => 'bearer', 'expires_in' => 5184000]),
            default => Http::response(['user_id' => '1789', 'username' => 'koleksi.evclub']),
        };
    });
}

function failInstagram(string $message, int $code): void
{
    test()->igError = ['message' => $message, 'code' => $code];
}

test('connecting stores the token encrypted, syncs posts, copies images and serves them to the website', function () {
    fakeInstagram([
        igMedia('1001'),
        igMedia('1002', ['media_type' => 'VIDEO', 'media_url' => 'https://scontent.cdninstagram.com/v/1002.mp4', 'thumbnail_url' => 'https://scontent.cdninstagram.com/v/1002-thumb.jpg']),
        igMedia('1003', ['media_type' => 'CAROUSEL_ALBUM', 'children' => ['data' => [['media_type' => 'VIDEO', 'thumbnail_url' => 'https://scontent.cdninstagram.com/v/1003-c.jpg']]]]),
        igMedia('1004', ['media_url' => 'https://evil.example.com/x.jpg']),   // bukan CDN Meta → dilewati
        igMedia('1005', ['permalink' => 'javascript:alert(1)']),             // link tidak valid → dilewati
    ]);

    $this->actingAs($this->admin)->put(route('instagram.update'), ['token' => ' '.IG_TOKEN."\n"])
        ->assertRedirect(route('instagram.edit'))
        ->assertSessionHas('success', fn ($m) => str_contains($m, '@koleksi.evclub') && str_contains($m, '3 postingan'));

    $raw = Setting::query()->find(InstagramFeed::CONNECTION_KEY)->value;
    expect($raw)->not->toContain(IG_TOKEN)
        ->and(app(InstagramFeed::class)->connection()['token'])->toBe(IG_TOKEN);

    expect(InstagramPost::query()->pluck('ig_id')->sort()->values()->all())->toBe(['1001', '1002', '1003']);
    InstagramPost::all()->each(fn ($p) => Storage::disk('public')->assertExists($p->image_path));
    Http::assertSent(fn ($r) => str_contains($r->url(), '1002-thumb.jpg'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example.com'));

    $this->withHeader('Authorization', 'Bearer '.config('services.frontend.api_token'))
        ->getJson(route('api.v1.instagram-posts'))->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', '1003')
        ->assertJsonPath('data.0.href', 'https://www.instagram.com/p/1003/')
        ->assertJsonMissing(['token' => IG_TOKEN]);

    $this->actingAs($this->admin)->get(route('instagram.edit'))
        ->assertOk()->assertSee('@koleksi.evclub')->assertSee('Terhubung')->assertDontSee(IG_TOKEN);
});

test('a later sync keeps existing images, adds new posts and removes old ones with their files', function () {
    fakeInstagram([igMedia('1001'), igMedia('1002')]);
    $feed = app(InstagramFeed::class);
    $feed->connect(IG_TOKEN, $this->admin);
    $feed->sync();
    $old = InstagramPost::query()->where('ig_id', '1001')->sole()->image_path;
    $keep = InstagramPost::query()->where('ig_id', '1002')->sole()->image_path;

    fakeInstagram([igMedia('1003'), igMedia('1002', ['caption' => 'Caption baru'])]);
    expect($feed->sync())->toBe(2);

    Storage::disk('public')->assertMissing($old);
    expect(InstagramPost::query()->where('ig_id', '1002')->sole())
        ->image_path->toBe($keep)
        ->caption->toBe('Caption baru');
    // gambar yang sudah tersalin dipakai ulang: hanya diunduh sekali (di sinkron pertama)
    expect(Http::recorded(fn ($r) => str_contains($r->url(), '/v/1002.jpg')))->toHaveCount(1);
});

test('an invalid token is rejected with a clear message and nothing is stored', function () {
    fakeInstagram([]);
    failInstagram('Invalid OAuth access token - Cannot parse access token', 190);

    $this->actingAs($this->admin)->put(route('instagram.update'), ['token' => IG_TOKEN])
        ->assertSessionHasErrors(['token' => 'Token tidak berlaku lagi (kedaluwarsa atau dicabut). Buat token baru di Meta for Developers lalu tempel di sini.']);
    $this->actingAs($this->admin)->put(route('instagram.update'), ['token' => 'bukan token <script>'])
        ->assertSessionHasErrors('token');

    expect(app(InstagramFeed::class)->isConnected())->toBeFalse();
});

test('a token revoked later is flagged for reconnection and the error never leaks the token', function () {
    fakeInstagram([igMedia('1001')]);
    $feed = app(InstagramFeed::class);
    $feed->connect(IG_TOKEN, $this->admin);
    $feed->sync();

    failInstagram('Error validating access token '.IG_TOKEN, 190);
    $this->artisan('instagram:sync')->assertSuccessful();

    $status = $feed->status();
    expect($status['needs_reconnect'])->toBeTrue()
        ->and($status['last_error'])->not->toContain(IG_TOKEN)
        ->and(InstagramPost::count())->toBe(1);   // postingan lama tetap tampil

    $this->actingAs($this->admin)->get(route('instagram.edit'))->assertSee('Perlu token baru');

    failInstagram('Unsupported get request '.IG_TOKEN, 100);
    $this->actingAs($this->admin)->post(route('instagram.sync'))
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Instagram menolak') && ! str_contains($m, IG_TOKEN));
});

test('the token is refreshed weekly but not within 24 hours of connecting', function () {
    fakeInstagram([]);
    $feed = app(InstagramFeed::class);
    $feed->connect(IG_TOKEN, $this->admin);

    expect($feed->refreshToken(force: true))->toBeFalse();   // < 24 jam

    Carbon::setTestNow(now()->addDays(3));
    $this->artisan('instagram:refresh-token')->assertSuccessful();
    expect($feed->connection()['token'])->toBe(IG_TOKEN);      // belum 7 hari

    Carbon::setTestNow(now()->addDays(5));
    $this->artisan('instagram:refresh-token')->assertSuccessful();
    expect($feed->connection()['token'])->toBe('IGAArefreshedtoken0987654321')
        ->and($feed->status()['expires_at']->toDateString())->toBe(now()->addDays(60)->toDateString());
});

test('without a token the scheduled commands do nothing and the API returns an empty list', function () {
    Http::fake();
    $this->artisan('instagram:sync')->assertSuccessful();
    $this->artisan('instagram:refresh-token')->assertSuccessful();
    Http::assertNothingSent();

    expect(app(InstagramFeed::class)->publicPosts())->toBe([]);
});

test('disconnecting removes the token but keeps the synced posts', function () {
    fakeInstagram([igMedia('1001')]);
    $feed = app(InstagramFeed::class);
    $feed->connect(IG_TOKEN, $this->admin);
    $feed->sync();

    $this->actingAs($this->admin)->delete(route('instagram.destroy'))->assertSessionHas('success');

    expect($feed->isConnected())->toBeFalse()->and(InstagramPost::count())->toBe(1);
});

test('admins without site-settings permissions cannot see or change Instagram', function () {
    $editor = User::factory()->create();
    $this->actingAs($editor)->get(route('instagram.edit'))->assertForbidden();
    $this->actingAs($editor)->put(route('instagram.update'), ['token' => IG_TOKEN])->assertForbidden();
    $this->actingAs($editor)->post(route('instagram.sync'))->assertForbidden();
    $this->actingAs($editor)->delete(route('instagram.destroy'))->assertForbidden();
});
