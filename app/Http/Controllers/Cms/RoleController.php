<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\RoleRequest;
use App\Services\CmsAccessService;
use App\Support\CmsPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Grup Akses = role Spatie + checklist permission per menu. Grup super-admin dikunci.
 */
class RoleController extends Controller
{
    public function __construct(private readonly CmsAccessService $access) {}

    public function index(): View
    {
        Gate::authorize('viewAny', Role::class);

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['users', 'permissions'])
            ->orderByRaw('case when name = ? then 0 else 1 end', [CmsPermissions::SUPER_ADMIN])
            ->orderBy('name')
            ->get();

        return view('pages.cms.roles.index', [
            'title' => 'Grup Akses',
            'roles' => $roles,
            'totalPermissions' => count(CmsPermissions::all()),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Role::class);

        return $this->form($request, new Role);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = DB::transaction(function () use ($request) {
            $role = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web']);
            $role->syncPermissions($request->validated('permissions'));

            return $role;
        });

        $this->access->audit($request->user(), 'role created', ['role_id' => $role->id, 'name' => $role->name, 'permissions' => $request->validated('permissions')]);

        return redirect()->route('roles.index')->with('success', "Grup {$role->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, Role $role): View
    {
        $this->ensureNotLocked($role);
        Gate::authorize('update', $role);

        return $this->form($request, $role);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $this->ensureNotLocked($role);

        $before = $role->permissions->pluck('name')->all();

        DB::transaction(function () use ($request, $role) {
            $role->update(['name' => $request->validated('name')]);
            $role->syncPermissions($request->validated('permissions'));
        });

        $after = $request->validated('permissions');
        $this->access->audit($request->user(), 'role updated', [
            'role_id' => $role->id,
            'name' => $role->name,
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ]);

        return redirect()->route('roles.index')->with('success', "Grup {$role->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->ensureNotLocked($role);
        Gate::authorize('delete', $role);

        if ($role->users()->exists()) {
            return back()->with('error', "Grup {$role->name} masih dipakai user. Pindahkan user ke grup lain terlebih dahulu.");
        }

        $role->delete();

        $this->access->audit($request->user(), 'role deleted', ['role_id' => $role->id, 'name' => $role->name]);

        return redirect()->route('roles.index')->with('success', "Grup {$role->name} berhasil dihapus.");
    }

    /** Grup super-admin tidak bisa diubah / dihapus oleh siapa pun (termasuk super-admin). */
    private function ensureNotLocked(Role $role): void
    {
        abort_if($role->guard_name !== 'web' || $this->access->isSuperAdminRole($role), 403, 'Grup super-admin tidak bisa diubah.');
    }

    private function form(Request $request, Role $role): View
    {
        return view('pages.cms.roles.form', [
            'title' => $role->exists ? 'Edit Grup Akses' : 'Tambah Grup Akses',
            'role' => $role,
            'groups' => CmsPermissions::grouped(),
            'selected' => old('permissions', $role->exists ? $role->permissions->pluck('name')->all() : []),
            'assignable' => $this->access->assignablePermissions($request->user())->all(),
            'usersCount' => $role->exists ? $role->users()->count() : 0,
        ]);
    }
}
