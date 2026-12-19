@extends('layouts.app')

@php
    $canUpdate = auth()->user()->can('site-settings.update');
    $fmt = fn ($d) => $d ? $d->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB' : '—';
    $cardClass = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]';
    $btnPrimary = 'bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center rounded-lg px-5 text-sm font-medium text-white disabled:opacity-60';
    $btnOutline = 'shadow-theme-xs inline-flex h-11 items-center rounded-lg border border-gray-300 bg-white px-5 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-60 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]';
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- Status koneksi & sinkron --}}
        <div class="{{ $cardClass }} xl:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Status</h3>
                @if ($status['connected'] && ! $status['needs_reconnect'])
                    <span class="bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-500 rounded-full px-2.5 py-0.5 text-theme-xs font-medium">Terhubung</span>
                @elseif ($status['connected'])
                    <span class="bg-error-50 text-error-700 dark:bg-error-500/15 dark:text-error-500 rounded-full px-2.5 py-0.5 text-theme-xs font-medium">Perlu token baru</span>
                @else
                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-theme-xs font-medium text-gray-700 dark:bg-white/5 dark:text-gray-400">Belum terhubung</span>
                @endif
            </div>

            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-5 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Akun</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        @if ($status['username'])
                            <a href="https://www.instagram.com/{{ $status['username'] }}" target="_blank" rel="noopener" class="text-brand-500 hover:underline">{{ '@'.$status['username'] }}</a>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Token dipasang</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $fmt($status['connected_at']) }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Token berlaku sampai</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        @if ($status['expires_at'])
                            {{ $fmt($status['expires_at']) }}
                        @elseif ($status['connected'])
                            ± 60 hari sejak dipasang <span class="block text-theme-xs font-normal text-gray-500">Diperpanjang otomatis tiap 7 hari</span>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Sinkron terakhir</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $fmt($status['last_synced_at']) }}
                        @if ($status['connected'])
                            <span class="block text-theme-xs font-normal text-gray-500">Otomatis tiap jam</span>
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($status['last_error'])
                <div class="border-error-500 bg-error-50 dark:border-error-500/30 dark:bg-error-500/15 mx-5 mb-5 rounded-lg border p-3">
                    <p class="text-theme-sm text-gray-700 dark:text-gray-300">
                        <strong>Gagal ({{ $fmt($status['last_error_at']) }}):</strong> {{ $status['last_error'] }}
                    </p>
                </div>
            @endif

            @if ($canUpdate && $status['connected'])
                <div class="flex flex-wrap justify-end gap-3 border-t border-gray-100 px-5 py-4 dark:border-gray-800">
                    <form method="POST" action="{{ route('instagram.destroy') }}"
                        onsubmit="return confirm('Putuskan Instagram? Token dihapus; postingan yang sudah tersinkron tetap tampil.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="{{ $btnOutline }}">Putuskan</button>
                    </form>
                    <form method="POST" action="{{ route('instagram.sync') }}" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <button type="submit" class="{{ $btnPrimary }}" :disabled="busy">
                            <span x-text="busy ? 'Menyinkronkan…' : 'Sinkron sekarang'"></span>
                        </button>
                    </form>
                </div>
            @endif
        </div>

        {{-- Tempel token --}}
        <div class="{{ $cardClass }}">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ $status['connected'] ? 'Ganti token' : 'Hubungkan Instagram' }}
                </h3>
            </div>
            <form method="POST" action="{{ route('instagram.update') }}" x-data="{ busy: false }" @submit="busy = true" class="space-y-4 px-5 py-5">
                @csrf
                @method('PUT')
                <fieldset @disabled(! $canUpdate) class="space-y-4">
                    <ol class="list-decimal space-y-1 pl-4 text-theme-sm text-gray-600 dark:text-gray-400">
                        <li>Meta for Developers → App → <em>Instagram → API setup with Instagram login</em>.</li>
                        <li><em>Generate access tokens</em> → <em>Add account</em> → login sebagai akun Instagram KOLEKSI.</li>
                        <li><em>Generate token</em> → salin, lalu tempel di bawah.</li>
                    </ol>
                    <div>
                        <label for="token" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">Token akses<span class="text-error-500">*</span></label>
                        <input type="password" id="token" name="token" autocomplete="off" spellcheck="false" placeholder="IG…"
                            class="shadow-theme-xs h-11 w-full rounded-lg border bg-transparent px-4 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 {{ $errors->has('token') ? 'border-error-500' : 'border-gray-300 dark:border-gray-700' }}" />
                        @error('token') <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p> @enderror
                        <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
                            Disimpan terenkripsi dan tidak ditampilkan lagi. Jangan kirim token lewat chat / e-mail.
                        </p>
                    </div>
                    @if ($canUpdate)
                        <button type="submit" class="{{ $btnPrimary }} w-full justify-center" :disabled="busy">
                            <span x-text="busy ? 'Menghubungkan…' : 'Simpan & Sinkron'"></span>
                        </button>
                    @endif
                </fieldset>
            </form>
        </div>
    </div>

    {{-- Postingan yang tampil di beranda --}}
    <div class="{{ $cardClass }} mt-6">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Tampil di beranda</h3>
        </div>
        @if ($posts->isEmpty())
            <p class="px-5 py-6 text-theme-sm text-gray-500 dark:text-gray-400">
                Belum ada postingan tersinkron. Selama kosong, beranda menampilkan gambar bawaan website.
            </p>
        @else
            <div class="grid grid-cols-2 gap-4 p-5 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($posts as $post)
                    <a href="{{ $post->permalink }}" target="_blank" rel="noopener" class="group block">
                        <div class="aspect-square overflow-hidden rounded-lg bg-gray-100 dark:bg-white/5">
                            <img src="{{ $post->image_url }}" alt="" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-105" />
                        </div>
                        <p class="mt-2 line-clamp-2 text-theme-xs text-gray-600 dark:text-gray-400">{{ $post->caption ?: '—' }}</p>
                        <p class="text-theme-xs text-gray-400">{{ $post->posted_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y') }}{{ $post->media_type === 'VIDEO' ? ' · Video' : '' }}</p>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
