<?php

use App\Models\LegalPage;
use App\Models\User;
use App\Support\RichTextSanitizer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config(['services.frontend.api_token' => 'test-token']);
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('both legal pages exist empty and the API needs the frontend token', function () {
    expect(LegalPage::query()->pluck('slug')->sort()->values()->all())->toBe(['kebijakan-privasi', 'syarat-ketentuan']);

    $this->getJson(route('api.v1.legal-pages.show', 'syarat-ketentuan'))->assertUnauthorized();

    $this->withToken('test-token')->getJson(route('api.v1.legal-pages.show', 'syarat-ketentuan'))->assertOk()
        ->assertJsonPath('data.title.id', 'Syarat & Ketentuan')
        ->assertJsonPath('data.title.en', 'Terms & Conditions')
        ->assertJsonPath('data.content.id', null)
        ->assertJsonPath('data.updated_at', null);

    $this->withToken('test-token')->getJson(route('api.v1.legal-pages.show', 'tidak-ada'))->assertNotFound();
});

test('admins edit a legal page; HTML is sanitized and reaches the website', function () {
    $this->actingAs($this->admin)->get(route('legal-pages.edit', 'kebijakan-privasi'))->assertOk()->assertSee('Kebijakan Privasi');

    $this->actingAs($this->admin)->put(route('legal-pages.update', 'kebijakan-privasi'), [
        'content_id' => '<h2>Data Anda</h2><p onclick="x()">Kami <strong>menjaga</strong> data.</p><script>alert(1)</script>',
        'content_en' => '<p>We protect your data.</p>',
    ])->assertSessionHasNoErrors()->assertRedirect(route('legal-pages.edit', 'kebijakan-privasi'));

    $page = LegalPage::query()->where('slug', 'kebijakan-privasi')->first();
    expect($page->content_id)->toBe('<h2>Data Anda</h2><p>Kami <strong>menjaga</strong> data.</p>')
        ->and($page->updated_by)->toBe($this->admin->id);

    $this->withToken('test-token')->getJson(route('api.v1.legal-pages.show', 'kebijakan-privasi'))->assertOk()
        ->assertJsonPath('data.content.id', '<h2>Data Anda</h2><p>Kami <strong>menjaga</strong> data.</p>')
        ->assertJsonPath('data.content.en', '<p>We protect your data.</p>')
        ->assertJsonPath('data.updated_at', fn ($v) => is_string($v));

    // Halaman lain tidak ikut berubah
    expect(LegalPage::query()->where('slug', 'syarat-ketentuan')->value('content_id'))->toBeNull();
});

test('the Indonesian text is required, English is optional and oversized input is rejected', function () {
    $this->actingAs($this->admin)->put(route('legal-pages.update', 'syarat-ketentuan'), [
        'content_id' => '<p></p>',
        'content_en' => '<p>Terms</p>',
    ])->assertSessionHasErrors('content_id');

    $this->actingAs($this->admin)->put(route('legal-pages.update', 'syarat-ketentuan'), [
        'content_id' => '<p>Syarat</p>',
        'content_en' => '',
    ])->assertSessionHasNoErrors();
    expect(LegalPage::query()->where('slug', 'syarat-ketentuan')->first()->content_en)->toBeNull();

    $this->actingAs($this->admin)->put(route('legal-pages.update', 'syarat-ketentuan'), [
        'content_id' => '<p>'.str_repeat('a', RichTextSanitizer::MAX_INPUT_LENGTH).'</p>',
    ])->assertSessionHasErrors('content_id');

    $this->actingAs($this->admin)->put(route('legal-pages.update', 'syarat-ketentuan'), [
        'content_id' => ['bukan', 'string'],
    ])->assertSessionHasErrors('content_id');
});

test('only admins with site-settings permission can open or save legal pages', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('legal-pages.edit', 'syarat-ketentuan'))->assertForbidden();
    $this->actingAs($member)->put(route('legal-pages.update', 'syarat-ketentuan'), ['content_id' => '<p>x</p>'])->assertForbidden();
    $this->actingAs($this->admin)->get('/legal-pages/tidak-ada')->assertNotFound();
});
