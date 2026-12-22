<?php

namespace Database\Seeders;

use App\Support\CmsPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Buat semua permission CMS (daftarnya di App\Support\CmsPermissions) + role super-admin.
     * Aman dijalankan berulang (entrypoint deploy menjalankannya setiap rilis).
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (CmsPermissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // super-admin tidak perlu diberi permission satu per satu: di-bypass lewat Gate::before (AppServiceProvider)
        Role::findOrCreate(CmsPermissions::SUPER_ADMIN, 'web');
    }
}
