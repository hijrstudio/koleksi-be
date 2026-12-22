<?php

namespace App\Policies;

use App\Models\User;
use App\Services\CmsAccessService;
use Spatie\Permission\Models\Role;

/**
 * Hak kelola Grup Akses (role Spatie). Super-admin di-bypass lewat Gate::before; grup super-admin
 * sendiri dikunci di RoleController untuk semua orang.
 */
class RolePolicy
{
    public function __construct(private readonly CmsAccessService $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.update') && $this->access->canManageRole($actor, $role);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('roles.delete') && $this->access->canManageRole($actor, $role);
    }
}
