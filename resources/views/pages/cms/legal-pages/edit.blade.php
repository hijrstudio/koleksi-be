@extends('layouts.app')

@php
    $canUpdate = auth()->user()->can('site-settings.update');
    $labelClass = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400';
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <form method="POST" action="{{ route('legal-pages.update', $page) }}"
        class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        @csrf
        @method('PUT')

        <fieldset @disabled(! $canUpdate) class="space-y-6 px-5 py-6 sm:px-6">
            <p class="text-theme-sm text-gray-500 dark:text-gray-400">
                Tampil di halaman <span class="font-medium text-gray-700 dark:text-gray-300">koleksi.club/{{ $page->slug }}</span>
                (link di footer website). Perubahan tampil di website dalam beberapa menit.
                @if ($page->content_id)
                    <br>Terakhir diperbarui {{ $page->updated_at->timezone('Asia/Jakarta')->translatedFormat('d F Y H:i') }} WIB
                    @if ($page->updater) oleh {{ $page->updater->name }} @endif.
                @endif
            </p>

            @foreach (['id' => 'Indonesia', 'en' => 'English'] as $lang => $langLabel)
                @php $field = "content_{$lang}"; @endphp
                <div>
                    <label for="{{ $field }}" class="{{ $labelClass }}">
                        Isi ({{ $langLabel }})@if ($lang === 'id')<span class="text-error-500">*</span>@endif
                    </label>
                    <x-form.rich-editor :id="$field" :name="$field" :value="old($field, $page->{$field})"
                        :disabled="! $canUpdate" :invalid="$errors->has($field)" />
                    @if ($lang === 'en')
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Jika kosong, website versi English memakai teks Indonesia.</p>
                    @endif
                    @error($field)
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </fieldset>

        @if ($canUpdate)
            <div class="flex justify-end border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
                <button type="submit" class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center rounded-lg px-5 text-sm font-medium text-white">
                    Simpan
                </button>
            </div>
        @endif
    </form>
@endsection
