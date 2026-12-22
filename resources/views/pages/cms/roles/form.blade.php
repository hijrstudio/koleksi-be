@extends('layouts.app')

@php
    $isEdit = $role->exists;
    $inputClass = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
    $borderClass = fn (string $field) => $errors->has($field) ? 'border-error-500' : 'border-gray-300 dark:border-gray-700';
    $hasLockedPermission = collect(App\Support\CmsPermissions::all())->diff($assignable)->isNotEmpty();
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    <form method="POST" action="{{ $isEdit ? route('roles.update', $role) : route('roles.store') }}"
        x-data="roleChecklist(@js(array_values($selected)), @js(array_values($assignable)))"
        class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="space-y-6 px-5 py-6 sm:px-6">
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                        Nama Grup<span class="text-error-500">*</span>
                    </label>
                    <input type="text" id="name" name="name" required maxlength="{{ App\Http\Requests\Cms\RoleRequest::MAX_NAME_LENGTH }}"
                        value="{{ old('name', $role->name) }}" placeholder="Contoh: Admin Konten"
                        class="{{ $inputClass }} {{ $borderClass('name') }}" />
                    @error('name')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>
                @if ($isEdit && $usersCount > 0)
                    <div class="flex items-end">
                        <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                            Dipakai {{ $usersCount }} user. Perubahan hak akses langsung berlaku untuk mereka.
                        </p>
                    </div>
                @endif
            </div>

            <div>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-400">Hak Akses Menu<span class="text-error-500">*</span></p>
                        <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                            "Lihat" otomatis tercentang bila aksi lain di menu yang sama dicentang (tanpa "Lihat", menu tidak tampil).
                        </p>
                    </div>
                    <div class="flex items-center gap-3 text-theme-xs">
                        <span class="text-gray-500 dark:text-gray-400"><span x-text="selected.length"></span> dicentang</span>
                        <button type="button" @click="setAll(true)" class="text-brand-500 hover:underline">Centang semua</button>
                        <button type="button" @click="setAll(false)" class="text-gray-500 hover:underline dark:text-gray-400">Kosongkan</button>
                    </div>
                </div>

                @if ($hasLockedPermission)
                    <p class="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-theme-xs text-gray-500 dark:bg-white/[0.03] dark:text-gray-400">
                        Hak akses yang tidak Anda miliki ditampilkan redup dan tidak bisa dicentang.
                    </p>
                @endif

                @error('permissions')
                    <p class="text-error-500 mb-3 text-theme-xs">{{ $message }}</p>
                @enderror
                @error('permissions.*')
                    <p class="text-error-500 mb-3 text-theme-xs">{{ $message }}</p>
                @enderror

                <div class="space-y-5">
                    @foreach ($groups as $groupName => $modules)
                        @php($groupPermissions = collect($modules)->flatMap(fn ($m) => collect($m['actions'])->pluck('name'))->values()->all())
                        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
                            <div class="flex items-center justify-between bg-gray-50 px-4 py-2.5 dark:bg-white/[0.03]">
                                <p class="text-theme-sm font-semibold text-gray-800 dark:text-white/90">{{ $groupName }}</p>
                                <label class="flex cursor-pointer items-center gap-2 text-theme-xs text-gray-600 dark:text-gray-400">
                                    <input type="checkbox" class="accent-brand-500 h-4 w-4"
                                        :checked="allChecked(@js($groupPermissions))"
                                        @change="setMany(@js($groupPermissions), $event.target.checked)" />
                                    Semua di grup ini
                                </label>
                            </div>

                            <div class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($modules as $module)
                                    @php($modulePermissions = collect($module['actions'])->pluck('name')->all())
                                    <div class="flex flex-col gap-3 px-4 py-3 lg:flex-row lg:items-center">
                                        <label class="flex min-w-0 cursor-pointer items-start gap-2 lg:w-80 lg:shrink-0">
                                            <input type="checkbox" class="accent-brand-500 mt-0.5 h-4 w-4 shrink-0"
                                                :checked="allChecked(@js($modulePermissions))"
                                                @change="setMany(@js($modulePermissions), $event.target.checked)" />
                                            <span class="min-w-0">
                                                <span class="block text-theme-sm font-medium text-gray-800 dark:text-white/90">{{ $module['label'] }}</span>
                                                @if ($module['hint'])
                                                    <span class="block text-theme-xs text-gray-500 dark:text-gray-400">{{ $module['hint'] }}</span>
                                                @endif
                                            </span>
                                        </label>

                                        <div class="flex flex-wrap gap-x-5 gap-y-2 pl-6 lg:pl-0">
                                            @foreach ($module['actions'] as $action)
                                                @php($allowed = in_array($action['name'], $assignable, true))
                                                <label @class([
                                                    'flex items-center gap-2 text-theme-sm text-gray-700 dark:text-gray-400',
                                                    'cursor-pointer' => $allowed,
                                                    'cursor-not-allowed opacity-40' => ! $allowed,
                                                ]) @if (! $allowed) title="Anda tidak memiliki hak ini" @endif>
                                                    <input type="checkbox" name="permissions[]" value="{{ $action['name'] }}"
                                                        class="accent-brand-500 h-4 w-4" @disabled(! $allowed)
                                                        :checked="selected.includes(@js($action['name']))"
                                                        @change="toggle(@js($action['name']), $event.target.checked)" />
                                                    {{ $action['label'] }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
            <a href="{{ route('roles.index') }}"
                class="shadow-theme-xs inline-flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]">
                Batal
            </a>
            <button type="submit"
                class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center justify-center rounded-lg px-5 text-sm font-medium text-white transition">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
            </button>
        </div>
    </form>

    <script>
        // Checklist hak akses. Hanya permission yang dimiliki pengelola (assignable) yang bisa diubah;
        // server tetap memvalidasi ulang semuanya (lihat RoleRequest).
        function roleChecklist(selected, assignable) {
            const viewOf = (name) => name.split('.')[0] + '.view';

            return {
                selected,
                assignable,
                allChecked(names) {
                    const usable = names.filter((n) => this.assignable.includes(n));
                    return usable.length > 0 && usable.every((n) => this.selected.includes(n));
                },
                toggle(name, checked) {
                    if (!this.assignable.includes(name)) return;
                    const prefix = name.split('.')[0] + '.';

                    if (checked) {
                        this.add(name);
                        // aksi lain butuh "Lihat" supaya menunya tampil
                        if (name !== viewOf(name) && this.assignable.includes(viewOf(name))) this.add(viewOf(name));
                    } else if (name === viewOf(name)) {
                        // "Lihat" dilepas = seluruh aksi menu itu tidak berguna, lepas semua
                        this.selected = this.selected.filter((n) => !n.startsWith(prefix));
                    } else {
                        this.selected = this.selected.filter((n) => n !== name);
                    }
                },
                setMany(names, checked) {
                    names.filter((n) => this.assignable.includes(n)).forEach((n) => {
                        if (checked) this.add(n);
                        else this.selected = this.selected.filter((s) => s !== n);
                    });
                },
                setAll(checked) {
                    this.selected = checked ? [...this.assignable] : [];
                },
                add(name) {
                    if (!this.selected.includes(name)) this.selected.push(name);
                },
            };
        }
    </script>
@endsection
