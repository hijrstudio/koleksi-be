<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * User CMS biasa: punya grup akses (wajib untuk masuk CMS) dengan permission tertentu saja.
 * Dipakai untuk menguji "boleh masuk CMS tapi tidak punya hak di modul X" (403).
 *
 * @param  list<string>  $permissions
 */
function cmsUser(array $permissions = [], array $attributes = []): App\Models\User
{
    $role = Spatie\Permission\Models\Role::create([
        'name' => 'grup-uji-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)),
        'guard_name' => 'web',
    ]);
    $role->syncPermissions($permissions);

    $user = App\Models\User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}
