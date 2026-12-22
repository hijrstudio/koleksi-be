<?php

use App\Models\User;
use App\Services\CmsAccessService;
use App\Support\CmsPermissions;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const STRONG_PASSWORD = 'Sementara123';

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(CmsPermissions::SUPER_ADMIN);

    /** User CMS dengan grup berisi permission tertentu. */
    $this->makeUser = function (array $permissions, array $attrs = []): User {
        $role = Role::create(['name' => 'grup-'.Str::random(6), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    };
});

// ---------- Grup Akses ----------

test('super admin creates a group from the checklist and "view" is added automatically', function () {
    $this->actingAs($this->admin)->post(route('roles.store'), [
        'name' => 'Admin Konten',
        'permissions' => ['news.create', 'news.update', 'faqs.view'],
    ])->assertRedirect(route('roles.index'));

    $role = Role::findByName('Admin Konten', 'web');
    expect($role->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['faqs.view', 'news.create', 'news.update', 'news.view']);
});

test('group form lists every module from the registry', function () {
    $this->actingAs($this->admin)->get(route('roles.create'))
        ->assertOk()
        ->assertSee('Kegiatan · Peserta')
        ->assertSee('Grup Akses')
        ->assertSee('value="transactions.verify"', false);
});

test('group rejects unknown permissions and the reserved super-admin name', function () {
    $this->actingAs($this->admin)->post(route('roles.store'), [
        'name' => 'Super-Admin',
        'permissions' => ['news.view', 'hack.everything'],
    ])->assertSessionHasErrors(['name', 'permissions.1']);
});

test('a manager cannot grant permissions they do not have', function () {
    $manager = ($this->makeUser)(['roles.view', 'roles.create', 'news.view']);

    $this->actingAs($manager)->post(route('roles.store'), [
        'name' => 'Naik Kelas',
        'permissions' => ['news.view', 'users.delete'],
    ])->assertSessionHasErrors('permissions.1');

    expect(Role::where('name', 'Naik Kelas')->exists())->toBeFalse();
});

test('a manager cannot edit a group that is more powerful than them', function () {
    $manager = ($this->makeUser)(['roles.view', 'roles.update', 'news.view']);
    $strong = Role::create(['name' => 'Keuangan', 'guard_name' => 'web']);
    $strong->syncPermissions(['transactions.view', 'transactions.export']);

    $this->actingAs($manager)->get(route('roles.edit', $strong))->assertForbidden();
    $this->actingAs($manager)->put(route('roles.update', $strong), ['name' => 'Keuangan', 'permissions' => ['news.view']])
        ->assertForbidden();
});

test('the super-admin group is locked, even for super admins', function () {
    $role = Role::findByName(CmsPermissions::SUPER_ADMIN, 'web');

    $this->actingAs($this->admin)->get(route('roles.edit', $role))->assertForbidden();
    $this->actingAs($this->admin)->put(route('roles.update', $role), ['name' => 'x', 'permissions' => ['news.view']])->assertForbidden();
    $this->actingAs($this->admin)->delete(route('roles.destroy', $role))->assertForbidden();
});

test('a group still used by users cannot be deleted', function () {
    $user = ($this->makeUser)(['news.view']);
    $role = $user->roles->first();

    $this->actingAs($this->admin)->delete(route('roles.destroy', $role))->assertSessionHas('error');
    expect(Role::whereKey($role->id)->exists())->toBeTrue();

    $user->syncRoles([]);
    $this->actingAs($this->admin)->delete(route('roles.destroy', $role))->assertRedirect(route('roles.index'));
    expect(Role::whereKey($role->id)->exists())->toBeFalse();
});

// ---------- User CMS ----------

test('super admin adds a user with a group; the temporary password must be changed first', function () {
    $role = Role::create(['name' => 'Admin FAQ', 'guard_name' => 'web']);
    $role->syncPermissions(['faqs.view']);

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Rina',
        'email' => 'RINA@Koleksi.club ',
        'role' => $role->id,
        'is_active' => '1',
        'password' => STRONG_PASSWORD,
        'password_confirmation' => STRONG_PASSWORD,
    ])->assertRedirect(route('users.index'));

    $rina = User::where('email', 'rina@koleksi.club')->firstOrFail();
    expect($rina->hasRole('Admin FAQ'))->toBeTrue()
        ->and($rina->must_change_password)->toBeTrue();

    auth()->logout();
    $this->post(route('signin.store'), ['email' => 'rina@koleksi.club', 'password' => STRONG_PASSWORD])
        ->assertRedirect(route('dashboard'));

    $this->get(route('faqs.index'))->assertRedirect(route('account.password.edit'));

    $this->put(route('account.password.update'), [
        'current_password' => STRONG_PASSWORD,
        'password' => 'BaruSekali456',
        'password_confirmation' => 'BaruSekali456',
    ])->assertRedirect(route('dashboard'));

    expect($rina->fresh()->must_change_password)->toBeFalse();
    $this->get(route('faqs.index'))->assertOk();
    $this->get(route('hero-banners.index'))->assertForbidden();
});

test('weak passwords are rejected', function () {
    $role = Role::create(['name' => 'Admin FAQ', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Lemah', 'email' => 'lemah@koleksi.club', 'role' => $role->id,
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('password');
});

test('sidebar only shows menus allowed by the group', function () {
    $user = ($this->makeUser)(['faqs.view']);

    $this->actingAs($user)->get(route('faqs.index'))
        ->assertOk()
        ->assertSee('FAQs')
        ->assertDontSee('Hero Banner')
        ->assertDontSee('User CMS');
});

test('a deactivated user is signed out on the next request and cannot sign in', function () {
    $user = ($this->makeUser)(['faqs.view'], ['email' => 'nonaktif@koleksi.club', 'password' => STRONG_PASSWORD]);

    $this->actingAs($user)->get(route('faqs.index'))->assertOk();

    $user->update(['is_active' => false]);
    $this->get(route('faqs.index'))->assertRedirect(route('signin'));
    $this->assertGuest();

    $this->post(route('signin.store'), ['email' => 'nonaktif@koleksi.club', 'password' => STRONG_PASSWORD])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('deactivating or resetting a password ends that user\'s sessions and tokens', function () {
    config(['session.driver' => 'database']); // seperti production; phpunit memakai driver array
    $user = ($this->makeUser)(['faqs.view']);
    $user->createToken('api');
    DB::table('sessions')->insert(['id' => 'sesi-lama', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)->put(route('users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'role' => $user->roles->first()->id,
        'is_active' => '1', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
    ])->assertRedirect(route('users.index'));

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->fresh()->must_change_password)->toBeTrue();
});

test('nobody can change their own group, deactivate or delete themselves', function () {
    $other = Role::create(['name' => 'Lain', 'guard_name' => 'web']);
    $superRole = Role::findByName(CmsPermissions::SUPER_ADMIN, 'web');

    $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
        'name' => 'Saya', 'email' => $this->admin->email, 'role' => $other->id, 'is_active' => '0',
    ])->assertSessionHasErrors(['role', 'is_active']);

    $this->actingAs($this->admin)->put(route('users.update', $this->admin), [
        'name' => 'Saya', 'email' => $this->admin->email, 'role' => $superRole->id, 'is_active' => '1',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->delete(route('users.destroy', $this->admin))->assertForbidden();
});

test('the last active super admin is detected (guards deactivate, demote & delete)', function () {
    $access = app(CmsAccessService::class);
    expect($access->isLastActiveSuperAdmin($this->admin))->toBeTrue();

    $second = User::factory()->create();
    $second->assignRole(CmsPermissions::SUPER_ADMIN);
    expect($access->isLastActiveSuperAdmin($this->admin))->toBeFalse();

    $second->update(['is_active' => false]);
    expect($access->isLastActiveSuperAdmin($this->admin))->toBeTrue()
        ->and($access->isLastActiveSuperAdmin($second->fresh()))->toBeFalse();

    // super-admin boleh menonaktifkan super-admin lain selama masih ada yang aktif
    $second->update(['is_active' => true]);
    $this->actingAs($this->admin)->put(route('users.update', $second), [
        'name' => $second->name, 'email' => $second->email,
        'role' => Role::findByName(CmsPermissions::SUPER_ADMIN, 'web')->id, 'is_active' => '0',
    ])->assertSessionHasNoErrors();
    expect($second->fresh()->is_active)->toBeFalse();
});

test('a manager cannot touch super admins or assign the super-admin group', function () {
    $manager = ($this->makeUser)(['users.view', 'users.create', 'users.update', 'users.delete', 'faqs.view']);
    $superRole = Role::findByName(CmsPermissions::SUPER_ADMIN, 'web');

    $this->actingAs($manager)->get(route('users.edit', $this->admin))->assertForbidden();
    $this->actingAs($manager)->delete(route('users.destroy', $this->admin))->assertForbidden();

    $this->actingAs($manager)->post(route('users.store'), [
        'name' => 'Penyusup', 'email' => 'penyusup@koleksi.club', 'role' => $superRole->id,
        'is_active' => '1', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
    ])->assertSessionHasErrors('role');

    expect(User::where('email', 'penyusup@koleksi.club')->exists())->toBeFalse();
});

test('a manager can manage users whose rights do not exceed their own', function () {
    $manager = ($this->makeUser)(['users.view', 'users.create', 'users.update', 'faqs.view']);
    $weak = Role::create(['name' => 'FAQ saja', 'guard_name' => 'web']);
    $weak->syncPermissions(['faqs.view']);
    $strong = Role::create(['name' => 'Keuangan', 'guard_name' => 'web']);
    $strong->syncPermissions(['transactions.view']);

    $this->actingAs($manager)->post(route('users.store'), [
        'name' => 'Staf', 'email' => 'staf@koleksi.club', 'role' => $weak->id,
        'is_active' => '1', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
    ])->assertSessionHasNoErrors();

    $this->actingAs($manager)->post(route('users.store'), [
        'name' => 'Staf 2', 'email' => 'staf2@koleksi.club', 'role' => $strong->id,
        'is_active' => '1', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
    ])->assertSessionHasErrors('role');

    $this->actingAs($manager)->get(route('users.create'))
        ->assertOk()->assertSee('FAQ saja')->assertDontSee('Keuangan');
});

test('template demo pages are for super admins only', function () {
    $user = ($this->makeUser)(['faqs.view']);

    $this->actingAs($user)->get(route('basic-tables'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('basic-tables'))->assertOk();
});

test('users without the permission cannot open user or group management', function () {
    $user = ($this->makeUser)(['faqs.view']);

    $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($user)->post(route('roles.store'), ['name' => 'x', 'permissions' => ['faqs.view']])->assertForbidden();
});

test('changing own password requires the current one', function () {
    $this->actingAs($this->admin)->put(route('account.password.update'), [
        'current_password' => 'salah',
        'password' => 'BaruSekali456',
        'password_confirmation' => 'BaruSekali456',
    ])->assertSessionHasErrors('current_password');
});

test('management pages render for super admins', function () {
    $user = ($this->makeUser)(['faqs.view'], ['name' => "D'Angelo <b>"]);
    $role = $user->roles->first();

    $this->actingAs($this->admin)->get(route('users.index'))
        ->assertOk()->assertSee('D&#039;Angelo &lt;b&gt;', false)->assertSee($role->name)->assertSee('Anda');
    $this->actingAs($this->admin)->get(route('users.index', ['role' => $role->id, 'status' => 'active', 'search' => 'angelo']))
        ->assertOk()->assertViewHas('users', fn ($page) => $page->pluck('id')->all() === [$user->id]);
    $this->actingAs($this->admin)->get(route('users.create'))->assertOk()->assertSee('Kata Sandi Sementara');
    $this->actingAs($this->admin)->get(route('users.edit', $user))->assertOk()->assertSee('Reset Kata Sandi');
    $this->actingAs($this->admin)->get(route('users.edit', $this->admin))->assertOk()->assertSee('Grup akses akun sendiri tidak bisa diubah.');
    $this->actingAs($this->admin)->get(route('roles.index'))
        ->assertOk()->assertSee('Semua menu &amp; aksi', false)->assertSee($role->name);
    $this->actingAs($this->admin)->get(route('roles.edit', $role))
        ->assertOk()->assertSee('value="faqs.view"', false);
    $this->actingAs($this->admin)->get(route('account.password.edit'))->assertOk()->assertSee('Kata Sandi Saat Ini');
});
