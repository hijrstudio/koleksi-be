<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\UserRequest;
use App\Models\User;
use App\Services\CmsAccessService;
use App\Support\CmsPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * User CMS (admin). Satu user = satu grup akses. Kata sandi dari admin bersifat sementara:
 * user wajib menggantinya saat login berikutnya.
 */
class UserController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private readonly CmsAccessService $access) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = $request->string('search')->trim()->toString();
        $roleId = $request->integer('role') ?: null;
        $status = $request->query('status');

        $users = User::query()
            ->with('roles:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('email', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($roleId, fn ($q) => $q->whereHas('roles', fn ($q) => $q->whereKey($roleId)))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('pages.cms.users.index', [
            'title' => 'User CMS',
            'users' => $users,
            'roles' => Role::query()->where('guard_name', 'web')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', User::class);

        return $this->form($request, new User);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $role = $request->selectedRole();

        $user = DB::transaction(function () use ($request, $role) {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
                'is_active' => $request->boolean('is_active'),
                'must_change_password' => true,
            ]);
            $user->syncRoles([$role]);

            return $user;
        });

        $this->access->audit($request->user(), 'user created', ['user_id' => $user->id, 'role' => $role->name, 'active' => $user->is_active]);

        return redirect()->route('users.index')
            ->with('success', "User {$user->name} berhasil ditambahkan. Kata sandi sementara wajib diganti saat login pertama.");
    }

    public function edit(Request $request, User $user): View
    {
        Gate::authorize('update', $user);

        return $this->form($request, $user);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $role = $request->selectedRole();
        $before = ['role' => $user->roles->first()?->name, 'active' => $user->is_active];
        $passwordReset = filled($request->validated('password'));

        DB::transaction(function () use ($request, $user, $role, $passwordReset) {
            $user->fill([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'is_active' => $request->boolean('is_active'),
            ]);

            if ($passwordReset) {
                $user->password = $request->validated('password');
                $user->must_change_password = true;
            }

            $user->save();
            $user->syncRoles([$role]);
        });

        // Akses dicabut / kata sandi di-reset: putus semua sesi user tsb (kecuali sesi admin sendiri)
        if (! $user->is_active || $passwordReset || $before['role'] !== $role->name) {
            $this->access->endSessions($user, $request->user()->is($user) ? $request->session()->getId() : null);
        }

        $this->access->audit($request->user(), 'user updated', [
            'user_id' => $user->id,
            'role' => [$before['role'], $role->name],
            'active' => [$before['active'], $user->is_active],
            'password_reset' => $passwordReset,
        ]);

        return redirect()->route('users.index')->with('success', "User {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        // Mengikat super-admin juga (Gate::before tidak melewati pengecekan ini)
        abort_if($request->user()->is($user), 403, 'Anda tidak bisa menghapus akun sendiri.');
        if ($this->access->isLastActiveSuperAdmin($user)) {
            return back()->with('error', 'Super-admin aktif terakhir tidak bisa dihapus.');
        }

        $this->access->endSessions($user);
        $user->delete();

        $this->access->audit($request->user(), 'user deleted', ['user_id' => $user->id]);

        return redirect()->route('users.index')->with('success', "User {$user->name} berhasil dihapus.");
    }

    private function form(Request $request, User $user): View
    {
        $actor = $request->user();
        $roles = $this->access->assignableRoles($actor);
        $currentRole = $user->roles->first();

        // Grup user saat ini tetap ditampilkan walau tidak bisa dipilih actor (mis. edit akun sendiri)
        if ($currentRole && ! $roles->contains('id', $currentRole->id)) {
            $roles->push($currentRole);
        }

        return view('pages.cms.users.form', [
            'title' => $user->exists ? 'Edit User CMS' : 'Tambah User CMS',
            'user' => $user,
            'roles' => $roles,
            'currentRoleId' => $currentRole?->id,
            'isSelf' => $actor->is($user),
            'isLastSuperAdmin' => $user->exists && $this->access->isLastActiveSuperAdmin($user),
            'passwordHint' => CmsPassword::HINT,
        ]);
    }
}
