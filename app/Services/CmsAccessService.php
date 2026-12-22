<?php

namespace App\Services;

use App\Models\User;
use App\Support\CmsPermissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Aturan anti eskalasi untuk User CMS & Grup Akses.
 *
 * Prinsip: pengelola (selain super-admin) hanya bisa memberi / mengelola hak yang dia miliki sendiri.
 * Jadi user dengan izin "users.update" tidak bisa menaikkan dirinya / orang lain melebihi haknya,
 * dan tidak bisa menyentuh super-admin maupun grup yang lebih berkuasa darinya.
 */
class CmsAccessService
{
    /**
     * Permission yang boleh dicentang / diberikan oleh $actor.
     *
     * @return Collection<int, string>
     */
    public function assignablePermissions(User $actor): Collection
    {
        if ($actor->isSuperAdmin()) {
            return collect(CmsPermissions::all());
        }

        return $actor->getAllPermissions()->pluck('name')
            ->intersect(CmsPermissions::all())
            ->values();
    }

    /** Grup boleh diubah / dihapus $actor: bukan super-admin & seluruh haknya dimiliki $actor. */
    public function canManageRole(User $actor, Role $role): bool
    {
        if ($this->isSuperAdminRole($role)) {
            return false; // super-admin dikunci, termasuk untuk sesama super-admin
        }

        return $actor->isSuperAdmin()
            || $role->permissions->pluck('name')->diff($this->assignablePermissions($actor))->isEmpty();
    }

    /** Grup boleh dipasang ke user oleh $actor. Grup super-admin hanya bisa dipasang oleh super-admin. */
    public function canAssignRole(User $actor, Role $role): bool
    {
        if ($this->isSuperAdminRole($role)) {
            return $actor->isSuperAdmin();
        }

        return $this->canManageRole($actor, $role);
    }

    /** User lain boleh diubah / dihapus $actor: super-admin hanya oleh super-admin, sisanya bila haknya tidak melebihi $actor. */
    public function canManageUser(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        return $target->getAllPermissions()->pluck('name')->diff($this->assignablePermissions($actor))->isEmpty();
    }

    /**
     * Grup yang boleh dipilih $actor saat membuat / mengubah user.
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(User $actor): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $role) => $this->canAssignRole($actor, $role))
            ->values();
    }

    public function isSuperAdminRole(Role $role): bool
    {
        return $role->name === CmsPermissions::SUPER_ADMIN;
    }

    /** $user adalah satu-satunya super-admin yang masih aktif (tidak boleh dinonaktifkan / dihapus / diturunkan). */
    public function isLastActiveSuperAdmin(User $user): bool
    {
        if (! $user->is_active || ! $user->isSuperAdmin()) {
            return false;
        }

        return ! User::role(CmsPermissions::SUPER_ADMIN)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->exists();
    }

    /**
     * Putus semua sesi login $user: sesi web (driver database), token API, & cookie "ingat saya".
     * Dipakai saat akun dinonaktifkan, kata sandinya di-reset admin, atau dihapus.
     */
    public function endSessions(User $user, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        }

        $user->tokens()->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    /**
     * Jejak audit perubahan akses CMS (siapa melakukan apa ke siapa). Tanpa kata sandi / data sensitif.
     *
     * @param  array<string, mixed>  $context
     */
    public function audit(User $actor, string $action, array $context = []): void
    {
        Log::info("CMS access: {$action}", ['actor_id' => $actor->getKey(), ...$context]);
    }
}
