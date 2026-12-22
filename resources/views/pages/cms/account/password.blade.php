@extends('layouts.app')

@php
    $inputClass = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
    $borderClass = fn (string $field) => $errors->has($field) ? 'border-error-500' : 'border-gray-300 dark:border-gray-700';
@endphp

@section('content')
    <x-common.page-breadcrumb pageTitle="Ganti Kata Sandi" />

    <x-cms.flash />

    @if ($mustChange && ! session('warning'))
        <div class="border-warning-500 bg-warning-50 dark:border-warning-500/30 dark:bg-warning-500/15 mb-6 rounded-xl border p-4">
            <p class="text-sm text-gray-700 dark:text-gray-300">Anda masih memakai kata sandi sementara dari admin. Ganti terlebih dahulu sebelum memakai CMS.</p>
        </div>
    @endif

    <form method="POST" action="{{ route('account.password.update') }}" x-data="{ show: false }"
        class="max-w-2xl rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        @csrf
        @method('PUT')

        <div class="space-y-5 px-5 py-6 sm:px-6">
            <div>
                <label for="current_password" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                    Kata Sandi Saat Ini<span class="text-error-500">*</span>
                </label>
                <input :type="show ? 'text' : 'password'" type="password" id="current_password" name="current_password" required
                    autocomplete="current-password" class="{{ $inputClass }} {{ $borderClass('current_password') }}" />
                @error('current_password')
                    <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                    Kata Sandi Baru<span class="text-error-500">*</span>
                </label>
                <input :type="show ? 'text' : 'password'" type="password" id="password" name="password" required autocomplete="new-password"
                    minlength="{{ App\Support\CmsPassword::MIN }}" maxlength="{{ App\Support\CmsPassword::MAX }}"
                    class="{{ $inputClass }} {{ $borderClass('password') }}" />
                <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">{{ $passwordHint }}</p>
                @error('password')
                    <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                    Ulangi Kata Sandi Baru<span class="text-error-500">*</span>
                </label>
                <input :type="show ? 'text' : 'password'" type="password" id="password_confirmation" name="password_confirmation" required
                    autocomplete="new-password" maxlength="{{ App\Support\CmsPassword::MAX }}"
                    class="{{ $inputClass }} {{ $borderClass('password') }}" />
            </div>

            <label class="flex cursor-pointer items-center gap-2 text-theme-xs text-gray-500 dark:text-gray-400">
                <input type="checkbox" x-model="show" class="accent-brand-500 h-4 w-4" />
                Tampilkan kata sandi
            </label>

            <p class="text-theme-xs text-gray-500 dark:text-gray-400">Setelah diganti, sesi login di perangkat lain akan diputus.</p>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
            <button type="submit"
                class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center justify-center rounded-lg px-5 text-sm font-medium text-white transition">
                Simpan Kata Sandi
            </button>
        </div>
    </form>
@endsection
