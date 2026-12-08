<?php

use App\Models\User;
use App\Services\SiteContact;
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

function contactPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'address' => '  Jl. Contoh   No. 1, Jakarta ',
        'email' => 'halo@koleksi.club',
        'phones' => [
            ['number' => '0818 700 111', 'label' => 'Sekretariat', 'whatsapp' => '1'],
            ['number' => '', 'label' => '', 'whatsapp' => '0'],   // baris kosong dari form: dibuang
            ['number' => '+62 813-1000-2000', 'label' => '', 'whatsapp' => '0'],
        ],
        'socials' => [
            'instagram' => 'https://www.instagram.com/koleksi.evclub',
            'linkedin' => '',
            'tiktok' => 'https://www.tiktok.com/@koleksi.evclub',
            'youtube' => 'https://youtube.com/@koleksi',
        ],
    ], $overrides);
}

test('before anything is saved the website gets the current footer contact', function () {
    $this->getJson(route('api.v1.site-settings'))->assertUnauthorized();

    $this->withToken('test-token')->getJson(route('api.v1.site-settings'))->assertOk()
        ->assertJsonPath('data.contact.email', 'halo@koleksi.club')
        ->assertJsonPath('data.contact.phones.0.number', '0818 700 111')
        ->assertJsonPath('data.contact.phones.0.tel', 'tel:+62818700111')
        ->assertJsonPath('data.contact.socials.instagram', 'https://www.instagram.com/koleksi.evclub');
});

test('admins edit the contact; several phones, whatsapp links and hidden empty socials reach the website', function () {
    $this->actingAs($this->admin)->get(route('site-contact.edit'))->assertOk()->assertSee('halo@koleksi.club');
    $this->actingAs($this->admin)->put(route('site-contact.update'), contactPayload())->assertSessionHasNoErrors();

    $this->withToken('test-token')->getJson(route('api.v1.site-settings'))->assertOk()
        ->assertJsonPath('data.contact.address', 'Jl. Contoh No. 1, Jakarta')
        ->assertJsonCount(2, 'data.contact.phones')
        ->assertJsonPath('data.contact.phones.0.label', 'Sekretariat')
        ->assertJsonPath('data.contact.phones.0.whatsapp_url', 'https://wa.me/62818700111')
        ->assertJsonPath('data.contact.phones.1.tel', 'tel:+6281310002000')
        ->assertJsonPath('data.contact.phones.1.whatsapp_url', null)
        ->assertJsonMissingPath('data.contact.socials.linkedin')
        ->assertJsonPath('data.contact.socials.tiktok', 'https://www.tiktok.com/@koleksi.evclub');
});

test('invalid input is rejected', function (array $overrides, string $field) {
    $this->actingAs($this->admin)->put(route('site-contact.update'), contactPayload($overrides))->assertSessionHasErrors($field);
    expect(app(SiteContact::class)->get())->toBe(SiteContact::DEFAULTS);
})->with([
    'social on another domain' => [['socials' => ['instagram' => 'https://evil.test/koleksi']], 'socials.instagram'],
    'lookalike domain' => [['socials' => ['youtube' => 'https://youtube.com.evil.test/x']], 'socials.youtube'],
    'not https' => [['socials' => ['tiktok' => 'http://www.tiktok.com/@koleksi']], 'socials.tiktok'],
    'javascript url' => [['socials' => ['linkedin' => 'javascript:alert(1)']], 'socials.linkedin'],
    'phone with letters' => [['phones' => [0 => ['number' => '0818 abc 111']]], 'phones.0.number'],
    'phone too short' => [['phones' => [0 => ['number' => '0812']]], 'phones.0.number'],
    'bad email' => [['email' => 'bukan-email'], 'email'],
    'empty address' => [['address' => '   '], 'address'],
]);

test('at most five phones', function () {
    $phones = array_fill(0, 6, ['number' => '0818 700 111', 'label' => '', 'whatsapp' => '0']);
    $payload = contactPayload();
    $payload['phones'] = $phones;

    $this->actingAs($this->admin)->put(route('site-contact.update'), $payload)->assertSessionHasErrors('phones');
});

test('admins without permission cannot view or change it', function () {
    $editor = User::factory()->create();

    $this->actingAs($editor)->get(route('site-contact.edit'))->assertForbidden();
    $this->actingAs($editor)->put(route('site-contact.update'), contactPayload())->assertForbidden();
});
