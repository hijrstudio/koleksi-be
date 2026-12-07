@extends('layouts.app')

@php
    $tz = 'Asia/Jakarta';
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/[0.03]">
        <p class="text-theme-sm text-gray-600 dark:text-gray-400">
            E-mail ajakan daftar ulang untuk anggota <strong>tidak aktif</strong> — termasuk data hasil impor yang masa aktifnya sudah habis
            sebelum diimpor, sehingga tidak pernah menerima pengingat H-30 / H-7 / hari-H maupun e-mail "keanggotaan tidak aktif".
            Isinya tombol <em>Daftar Ulang</em> ke Dasbor dan petunjuk lupa / atur kata sandi.
        </p>
        <ul class="mt-3 list-inside list-disc text-theme-xs text-gray-500 dark:text-gray-400">
            <li>Blast boleh diulang. Anggota yang baru menerima e-mail perpanjangan baru ikut lagi setelah <strong>{{ $cooldownDays }} hari</strong>, jadi tombol aman diklik berkali-kali.</li>
            <li>Anggota tanpa e-mail menerima notifikasi lonceng di website saja.</li>
            <li>E-mail dikirim bertahap lewat antrian (jeda 3 detik), supaya server e-mail tidak membanjir.</li>
        </ul>

        <div class="mt-5 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap gap-6 text-theme-sm">
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Akan dikirimi</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ number_format($total, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Belum pernah dikirimi</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ number_format($neverNotified, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Lewat e-mail</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ number_format($withEmail, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Total blast terkirim</p>
                    <p class="text-title-sm font-bold text-gray-800 dark:text-white/90">{{ number_format($sentCount, 0, ',', '.') }}</p>
                    @if ($lastSentAt)
                        <p class="text-theme-xs text-gray-400">terakhir {{ \Illuminate\Support\Carbon::parse($lastSentAt)->timezone($tz)->format('d M Y H:i') }}</p>
                    @endif
                </div>
            </div>

            @if ($total > 0)
                <form method="POST" action="{{ route('members.reactivation.send') }}"
                    x-data="{ busy: false }"
                    @submit.prevent="if (! busy && confirm(@js('Kirim blast renewal ke '.$total.' anggota tidak aktif?'))) { busy = true; $el.submit() }">
                    @csrf
                    <button type="submit" :disabled="busy"
                        class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs inline-flex h-11 items-center rounded-lg px-5 text-sm font-medium text-white disabled:opacity-60">
                        <span x-text="busy ? 'Mengirim…' : @js('Kirim ke '.$total.' anggota')"></span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Penerima</h3>
        </div>
        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        @foreach (['No. Lambung', 'Nama', 'E-mail', 'Periode iuran berakhir', 'Terakhir dikirimi'] as $heading)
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
                            <td class="px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">{{ $member->email ?: 'tanpa e-mail (lonceng saja)' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">{{ $member->paid_until?->format('d M Y') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-theme-sm text-gray-500 dark:text-gray-400">
                                {{ $member->last_notified_at ? \Illuminate\Support\Carbon::parse($member->last_notified_at)->timezone($tz)->format('d M Y H:i') : 'belum pernah' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-theme-sm text-gray-500 dark:text-gray-400">Tidak ada anggota yang perlu dikirimi saat ini — semua anggota tidak aktif baru menerima e-mail dalam {{ $cooldownDays }} hari terakhir.</td>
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
