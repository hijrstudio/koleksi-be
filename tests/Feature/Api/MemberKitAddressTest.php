<?php

use App\Models\Member;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/** Alamat paket starter kit: sama dengan domisili (default), atau ditulis sendiri. */
beforeEach(function () {
    DB::table('provinces')->insert(['code' => '31', 'name' => 'DKI JAKARTA']);
    DB::table('regencies')->insert(['code' => '31.74', 'province_code' => '31', 'name' => 'KOTA JAKARTA SELATAN']);
    $this->member = Member::factory()->create(['alamat' => 'Jl. Melati 1', 'city_code' => '31.74', 'has_vehicle' => false]);
    Sanctum::actingAs($this->member);
});

function updateKit(array $data)
{
    return test()->postJson(route('api.v1.member.profile.update'), [
        'nama_lengkap' => 'Budi Santoso', 'no_hp' => '081234567890', 'has_vehicle' => '0', ...$data,
    ]);
}

test('a member can send the starter kit to another address', function () {
    expect($this->member->kitShippingAddress())->toBe('Jl. Melati 1, KOTA JAKARTA SELATAN');

    updateKit(['kit_same_address' => '0', 'kit_address' => ''])->assertJsonValidationErrors('kit_address');
    updateKit(['kit_same_address' => '0', 'kit_address' => "Kantor PT Maju\nJl. Sudirman 5, Jakarta 10220"])->assertOk();

    expect($this->member->fresh())->kit_same_address->toBeFalse()
        ->kitShippingAddress()->toBe("Kantor PT Maju\nJl. Sudirman 5, Jakarta 10220");
    $this->getJson(route('api.v1.member.profile.show'))
        ->assertJsonPath('data.kit_same_address', false)
        ->assertJsonPath('data.kit_address', "Kantor PT Maju\nJl. Sudirman 5, Jakarta 10220");

    // Kembali ke "sama dengan domisili": alamat lain tidak disimpan
    updateKit(['alamat' => 'Jl. Melati 1', 'kit_same_address' => '1', 'kit_address' => 'diabaikan'])->assertOk();
    expect($this->member->fresh())->kit_same_address->toBeTrue()->kit_address->toBeNull();
});

test('older clients that do not send the field keep the current choice', function () {
    $this->member->update(['kit_same_address' => false, 'kit_address' => 'Jl. Lain 2']);
    updateKit([])->assertOk();
    expect($this->member->fresh())->kit_same_address->toBeFalse()->kit_address->toBe('Jl. Lain 2');
});

test('the CMS shows and edits the starter kit address', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $this->member->update(['kit_same_address' => false, 'kit_address' => 'Jl. Kenanga 9']);

    $this->actingAs($admin)->get(route('members.show', $this->member))->assertOk()
        ->assertSee('Alamat Starter Kit')->assertSee('Jl. Kenanga 9');
    $this->get(route('members.edit', $this->member))->assertOk()->assertSee('Alamat Pengiriman Starter Kit');
});
