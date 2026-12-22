<?php

namespace App\Policies;

use App\Models\User;
use App\Services\CmsAccessService;

/**
 * Hak kelola User CMS. Super-admin di-bypass lewat Gate::before; aturan yang juga mengikat
 * super-admin (tidak menghapus diri sendiri, super-admin aktif terakhir) ada di UserController.
 */
class UserPolicy
{
    public function __construct(private readonly CmsAccessService $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('users.update') && $this->access->canManageUser($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can('users.delete')
            && ! $actor->is($target)
            && $this->access->canManageUser($actor, $target);
    }
}
