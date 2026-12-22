@extends('layouts.app')

@php
    $isEdit = $user->exists;
    $inputClass = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
    $borderClass = fn (string $field) => $errors->has($field) ? 'border-error-500' : 'border-gray-300 dark:border-gray-700';
    $selectedRole = (int) old('role', $currentRoleId);
    $active = (bool) old('is_active', $isEdit ? $user->is_active : true);
    // Grup & status akun sendiri / super-admin aktif terakhir dikunci (divalidasi juga di server)
    $roleLocked = $isSelf || $isLastSuperAdmin;
    $activeLocked = $isSelf || $isLastSuperAdmin;
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    <form method="POST" action="{{ $isEdit ? route('users.update', $user) : route('users.store') }}" autocomplete="off"
        class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="space-y-6 px-5 py-6 sm:px-6">
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <!-- Nama -->
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                        Nama<span class="text-error-500">*</span>
                    </label>
                    <input type="text" id="name" name="name" maxlength="100" required
                        value="{{ old('name', $user->name) }}" placeholder="Nama lengkap"
                        class="{{ $inputClass }} {{ $borderClass('name') }}" />
                    @error('name')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Email -->
                <div>
                    <label for="email" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                        Email<span class="text-error-500">*</span>
                    </label>
                    <input type="email" id="email" name="email" maxlength="255" required autocomplete="off"
                        value="{{ old('email', $user->email) }}" placeholder="nama@contoh.com"
                        class="{{ $inputClass }} {{ $borderClass('email') }}" />
                    <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Dipakai untuk login ke CMS.</p>
                    @error('email')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Grup akses -->
                <div>
                    <label for="role" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                        Grup Akses<span class="text-error-500">*</span>
                    </label>
                    @if ($roleLocked)
                        {{-- select disabled tidak ikut terkirim: kirim nilai saat ini lewat hidden input --}}
                        <input type="hidden" name="role" value="{{ $currentRoleId }}" />
                    @endif
                    <select id="role" @if (! $roleLocked) name="role" @endif required @disabled($roleLocked)
                        class="{{ $inputClass }} {{ $borderClass('role') }} select-chevron disabled:cursor-not-allowed disabled:opacity-60">
                        <option value="">Pilih grup akses</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected($selectedRole === $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                    @if ($isSelf)
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Grup akses akun sendiri tidak bisa diubah.</p>
                    @elseif ($isLastSuperAdmin)
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Super-admin aktif terakhir: grupnya tidak bisa diganti.</p>
                    @elseif ($roles->isEmpty())
                        <p class="mt-1.5 text-theme-xs text-warning-600">Belum ada grup yang bisa Anda berikan. Buat grup di menu Grup Akses.</p>
                    @else
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Menu yang bisa diakses mengikuti checklist grup ini.</p>
                    @endif
                    @error('role')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Status -->
                <div>
                    <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">Status</span>
                    @if ($activeLocked)
                        <input type="hidden" name="is_active" value="1" />
                    @else
                        <input type="hidden" name="is_active" value="0" />
                    @endif
                    <label class="flex h-11 cursor-pointer items-center gap-2 text-sm text-gray-700 dark:text-gray-400 @if ($activeLocked) cursor-not-allowed opacity-60 @endif">
                        <input type="checkbox" value="1" @if (! $activeLocked) name="is_active" @endif @checked($active) @disabled($activeLocked)
                            class="accent-brand-500 h-4 w-4" />
                        Aktif (boleh login ke CMS)
                    </label>
                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                        @if ($activeLocked)
                            {{ $isSelf ? 'Akun sendiri tidak bisa dinonaktifkan.' : 'Super-admin aktif terakhir tidak bisa dinonaktifkan.' }}
                        @else
                            Nonaktifkan untuk mencabut akses tanpa menghapus jejak aktivitasnya. Sesi login yang sedang berjalan ikut diputus.
                        @endif
                    </p>
                    @error('is_active')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Kata sandi -->
            <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <p class="text-sm font-medium text-gray-800 dark:text-white/90">
                    {{ $isEdit ? 'Reset Kata Sandi' : 'Kata Sandi Sementara' }}
                </p>
                <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">
                    @if ($isEdit)
                        Kosongkan bila tidak ingin mengubah. Bila diisi, user wajib menggantinya saat login berikutnya dan semua sesi login-nya diputus.
                    @else
                        User wajib mengganti kata sandi ini saat login pertama. Sampaikan ke user lewat jalur pribadi.
                    @endif
                    {{ $passwordHint }}
                </p>

                <div class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-2" x-data="{ show: false }">
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                            Kata Sandi @if (! $isEdit)<span class="text-error-500">*</span>@endif
                        </label>
                        <input :type="show ? 'text' : 'password'" type="password" id="password" name="password" autocomplete="new-password"
                            minlength="{{ App\Support\CmsPassword::MIN }}" maxlength="{{ App\Support\CmsPassword::MAX }}" @required(! $isEdit)
                            class="{{ $inputClass }} {{ $borderClass('password') }}" />
                        @error('password')
                            <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                            Ulangi Kata Sandi @if (! $isEdit)<span class="text-error-500">*</span>@endif
                        </label>
                        <input :type="show ? 'text' : 'password'" type="password" id="password_confirmation" name="password_confirmation"
                            autocomplete="new-password" maxlength="{{ App\Support\CmsPassword::MAX }}" @required(! $isEdit)
                            class="{{ $inputClass }} {{ $borderClass('password') }}" />
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-theme-xs text-gray-500 dark:text-gray-400 md:col-span-2">
                        <input type="checkbox" x-model="show" class="accent-brand-500 h-4 w-4" />
                        Tampilkan kata sandi
                    </label>
                </div>
            </div>

            @if ($isEdit)
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    Dibuat {{ $user->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} ·
                    Login terakhir {{ $user->last_login_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? 'belum pernah' }}
                </p>
            @endif
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
            <a href="{{ route('users.index') }}"
                class="shadow-theme-xs inline-flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]">
                Batal
            </a>
            <button type="submit"
                class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center justify-center rounded-lg px-5 text-sm font-medium text-white transition">
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan' }}
            </button>
        </div>
    </form>
@endsection
