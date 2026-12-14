@extends('layouts.app')

@php
    $tz = 'Asia/Jakarta';
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/[0.03]">
        <p class="text-theme-sm text-gray-600 dark:text-gray-400">
            E-mail data login MyProfile (username = e-mail, password sementara) untuk anggota <strong>hasil impor data lama</strong>
            yang <strong>belum mengganti password</strong> — baik yang belum pernah masuk maupun yang masih memakai password awal.
            Pendaftar lewat website dan member yang ditambahkan dari CMS tidak ikut.
        </p>
        <ul class="mt-3 list-inside list-disc text-theme-xs text-gray-500 dark:text-gray-400">
            <li>Setiap kiriman membuat <strong>password acak baru</strong>; password lama anggota tersebut tidak berlaku lagi. Password tidak disimpan atau ditampilkan di CMS.</li>
            <li>Password baru diganti tepat saat e-mail terkirim. Kalau pengiriman gagal, password lama tetap berlaku.</li>
            <li>Anggota yang sudah mengganti password otomatis tidak ikut. Kirim ulang ke anggota yang sama baru bisa setelah <strong>{{ $cooldownDays }} hari</strong>.</li>
            <li>Maksimal {{ $maxBatch }} anggota per klik (kuota harian server e-mail, dipakai juga e-mail lain). E-mail dikirim bertahap (jeda 3 detik).</li>
        </ul>

        <div class="mt-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-wrap gap-6 text-theme-sm">
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Akan dikirimi</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $fmt($total) }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Belum pernah login</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $fmt($neverLoggedIn) }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Belum pernah dikirimi</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $fmt($neverSent) }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Total belum ganti password</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $fmt($candidates) }}</p>
                </div>
            </div>

            @if ($total > 0)
                <form method="POST" action="{{ route('members.login-invites.send') }}" class="flex items-end gap-3"
                    x-data="{ busy: false, limit: {{ $defaultBatch }} }"
                    @submit.prevent="if (! busy && confirm('Kirim data login dengan password baru ke ' + limit + ' anggota? Password lama mereka tidak berlaku lagi.')) { busy = true; $el.submit() }">
                    @csrf
                    <div>
                        <label for="limit" class="mb-1.5 block text-theme-xs font-medium text-gray-700 dark:text-gray-400">Jumlah anggota</label>
                        <input type="number" id="limit" name="limit" x-model.number="limit" min="1" max="{{ min($maxBatch, $total) }}" required
                            class="shadow-theme-xs h-11 w-28 rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" />
                    </div>
                    <button type="submit" :disabled="busy"
                        class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs inline-flex h-11 items-center rounded-lg px-5 text-sm font-medium text-white disabled:opacity-60">
                        <span x-text="busy ? 'Mengirim…' : 'Kirim Blast Login'"></span>
                    </button>
                </form>
            @endif
        </div>
        @error('limit')
            <p class="text-error-500 mt-2 text-theme-xs">{{ $message }}</p>
        @enderror
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Anggota hasil impor yang belum ganti password</h3>
        </div>
        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        @foreach (['No. Lambung', 'Nama', 'E-mail', 'Login terakhir', 'Blast login terakhir'] as $heading)
                            <th class="whitespace-nowrap px-5 py-3 text-left text-theme-xs font-medium text-gray-500 dark:text-gray-400">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($members as $member)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-3 text-theme-sm text-gray-700 dark:text-gray-300">{{ $member->noLambungLabel() }}</td>
                            <td class="px-5 py-3 text-theme-sm">
                                <a href="{{ route('members.show', $member) }}" class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90">{{ $member->nama_lengkap }}</a>
                            </td>
                            <td class="px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">{{ $member->email }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">
                                {{ $member->last_login_at ? $member->last_login_at->timezone($tz)->format('d M Y H:i') : 'belum pernah' }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">
                                {{ $member->login_invite_sent_at ? $member->login_invite_sent_at->timezone($tz)->format('d M Y H:i') : 'belum pernah' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-theme-sm text-gray-500 dark:text-gray-400">Semua anggota hasil impor sudah mengganti password.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($members->hasPages())
            <div class="border-t border-gray-100 px-5 py-4 dark:border-gray-800">{{ $members->links() }}</div>
        @endif
    </div>
@endsection
