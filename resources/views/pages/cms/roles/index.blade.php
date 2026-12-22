@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Grup Akses" />

    <x-cms.flash />

    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex flex-col gap-4 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-gray-800">
            <p class="text-theme-sm text-gray-500 dark:text-gray-400">
                Grup menentukan menu & aksi CMS yang bisa diakses user. Satu user memiliki satu grup.
            </p>

            @can('create', Spatie\Permission\Models\Role::class)
                <a href="{{ route('roles.create') }}"
                    class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-lg px-4 text-sm font-medium text-white transition">
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10 4.167v11.666M4.167 10h11.666" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                    Tambah Grup
                </a>
            @endcan
        </div>

        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        @foreach (['Nama Grup', 'Hak Akses', 'Jumlah User', ''] as $heading)
                            <th class="px-5 py-3 text-left text-theme-xs font-medium text-gray-500 dark:text-gray-400">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($roles as $role)
                        @php($locked = $role->name === App\Support\CmsPermissions::SUPER_ADMIN)
                        <tr>
                            <td class="px-5 py-4">
                                <p class="text-theme-sm font-medium text-gray-800 dark:text-white/90">{{ $role->name }}</p>
                                @if ($locked)
                                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">Grup sistem · tidak bisa diubah atau dihapus</p>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-theme-sm text-gray-500 dark:text-gray-400">
                                {{ $locked ? 'Semua menu & aksi' : $role->permissions_count.' dari '.$totalPermissions }}
                            </td>
                            <td class="px-5 py-4 text-theme-sm text-gray-500 dark:text-gray-400">
                                @can('users.view')
                                    <a href="{{ route('users.index', ['role' => $role->id]) }}" class="hover:text-brand-500 underline-offset-2 hover:underline">{{ $role->users_count }} user</a>
                                @else
                                    {{ $role->users_count }} user
                                @endcan
                            </td>
                            <td class="px-5 py-4">
                                @unless ($locked)
                                    <div class="flex items-center justify-end gap-2">
                                        @can('update', $role)
                                            <a href="{{ route('roles.edit', $role) }}"
                                                class="rounded-lg border border-gray-300 px-3 py-1.5 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/[0.03]">
                                                Edit
                                            </a>
                                        @endcan
                                        @can('delete', $role)
                                            <form method="POST" action="{{ route('roles.destroy', $role) }}" x-data="{ name: @js($role->name) }"
                                                @submit.prevent="if (confirm('Hapus grup ' + name + '?')) $el.submit()">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" @disabled($role->users_count > 0)
                                                    title="{{ $role->users_count > 0 ? 'Masih dipakai user' : '' }}"
                                                    class="border-error-300 text-error-600 hover:bg-error-50 dark:border-error-500/40 dark:text-error-500 dark:hover:bg-error-500/10 rounded-lg border px-3 py-1.5 text-theme-sm font-medium disabled:cursor-not-allowed disabled:opacity-40">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
