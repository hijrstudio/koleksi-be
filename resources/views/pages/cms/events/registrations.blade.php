@extends('layouts.app')

@php
    use App\Http\Controllers\Cms\EventRegistrationController as Reg;
    use App\Http\Controllers\Cms\TransactionController as Tx;
    use App\Models\EventParticipant;
    use App\Models\EventRegistration;

    $rupiah = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $control = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $outline = 'inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-white/[0.03]';
    $tabClass = fn (bool $active) => $active
        ? 'border-brand-500 text-brand-600 dark:text-brand-400'
        : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300';
    $canUpdate = auth()->user()->can('event-registrations.update');
    $today = now('Asia/Jakarta')->toDateString();
    $filters = array_filter(['status' => $currentStatus, 'search' => request('search')]);
    $categoryHint = collect($recap['categories'])->map(fn ($n, $key) => EventParticipant::LABELS[$key].' '.$n)->implode(' · ');
    $shirtHint = collect($recap['shirts'])->map(fn ($n, $size) => $size.' '.$n)->implode(' · ');
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $event->translate('title', 'id') }}</h2>
            <p class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
                {{ $event->start_date->translatedFormat('d M Y') }} · {{ $event->location }} ·
                @if ($event->isRegistrationOpen())
                    Pendaftaran dibuka sampai {{ \Illuminate\Support\Carbon::parse($event->registrationDeadline())->translatedFormat('d M Y') }}
                @else
                    Pendaftaran ditutup
                @endif
            </p>
        </div>
        <a href="{{ route('events.index') }}" class="{{ $outline }} shrink-0">Kembali</a>
    </div>

    {{-- Rekap: hanya pendaftaran terkonfirmasi --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        @foreach ([
            ['Peserta terkonfirmasi', number_format($recap['persons'], 0, ',', '.').($event->quota ? ' / '.number_format($event->quota, 0, ',', '.') : ''), $categoryHint],
            ['Pemasukan', $rupiah($recap['income']), $counts['confirmed'].' pendaftaran'],
            ['Ukuran kaos', $shirtHint ?: '—', $event->shirt_size_enabled ? 'Peserta terkonfirmasi' : 'Tidak ditanyakan di kegiatan ini'],
        ] as [$label, $value, $hint])
            <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
                <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="mt-2 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $value }}</p>
                <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>
            </div>
        @endforeach
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        <div class="flex gap-6 overflow-x-auto border-b border-gray-100 px-5 dark:border-gray-800">
            @foreach (Reg::STATUSES as $key => $label)
                <a href="{{ route('events.registrations.index', [$event, 'status' => $key]) }}"
                    class="-mb-px border-b-2 py-3.5 text-sm font-medium whitespace-nowrap {{ $tabClass($currentStatus === $key) }}">
                    {{ $label }} <span class="ml-1 text-theme-xs text-gray-400">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </div>

        <div class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-gray-800">
            <form method="GET" action="{{ route('events.registrations.index', $event) }}" class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <input type="hidden" name="status" value="{{ $currentStatus }}">
                <input type="search" name="search" value="{{ request('search') }}" maxlength="100" placeholder="Cari nama, kode, No. HP..." class="{{ $control }} sm:w-72" />
                <button type="submit" class="{{ $outline }}">Cari</button>
            </form>
            @can('event-registrations.export')
                <a href="{{ route('events.registrations.export', [$event, ...$filters]) }}" class="{{ $outline }}">Ekspor CSV</a>
            @endcan
        </div>

        <div class="max-w-full overflow-x-auto">
            <table class="min-w-full">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        @foreach (['Pendaftar', 'Peserta', 'Total', 'Pembayaran', ''] as $heading)
                            <th class="whitespace-nowrap px-5 py-3 text-left text-theme-xs font-medium text-gray-500 dark:text-gray-400">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($rows as $row)
                        @php($payment = $row->payments->firstWhere('status', 'success') ?? $row->payments->firstWhere('status', 'refunded') ?? $row->payments->first())
                        <tr class="align-top">
                            <td class="px-5 py-4 text-theme-sm">
                                @if ($row->member)
                                    <a href="{{ route('members.show', $row->member) }}" class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90">{{ $row->member->nama_lengkap }}</a>
                                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">{{ $row->member->noLambungLabel() }} · {{ $row->phone }}</p>
                                @endif
                                <p class="mt-1 font-mono text-theme-xs text-gray-500 dark:text-gray-400">{{ $row->code }}</p>
                                <p class="text-theme-xs text-gray-400">{{ Tx::wib((string) $row->created_at) }} WIB</p>
                            </td>
                            <td class="px-5 py-4 text-theme-sm text-gray-700 dark:text-gray-300">
                                <ol class="list-decimal space-y-1 pl-4">
                                    @foreach ($row->participants as $p)
                                        <li>
                                            {{ $p->name }}
                                            <span class="text-theme-xs text-gray-500 dark:text-gray-400">
                                                {{ EventParticipant::LABELS[$p->category] }}@if ($p->age !== null) {{ $p->age }} th @endif
                                                · {{ $rupiah($p->price) }}@if ($p->shirt_size) · Kaos {{ $p->shirt_size }} @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-theme-sm font-medium text-gray-800 dark:text-white/90">
                                {{ $rupiah($row->total) }}
                                <p class="text-theme-xs font-normal text-gray-500 dark:text-gray-400">{{ $row->persons }} orang</p>
                            </td>
                            <td class="max-w-xs px-5 py-4 text-theme-xs text-gray-500 dark:text-gray-400">
                                @if ($row->payment_method)
                                    <p class="text-theme-sm text-gray-700 dark:text-gray-300">
                                        {{ Reg::METHODS[$row->payment_method] ?? $row->payment_method }}@if ($row->recorder) · {{ $row->recorder->name }} @endif
                                    </p>
                                    @if ($row->paid_at)
                                        <p>{{ Tx::wib((string) $row->paid_at) }} WIB</p>
                                    @endif
                                @elseif ($row->isPending())
                                    <p>{{ $row->held_until?->isFuture() ? 'QRIS masih berlaku, kursi ditahan' : 'QRIS kedaluwarsa, kursi dilepas' }}</p>
                                @endif
                                @if ($payment)
                                    <p class="font-mono break-all">{{ $payment->merchant_ref }}</p>
                                @endif
                                @if ($row->notes)
                                    <p class="mt-1">{{ $row->notes }}</p>
                                @endif
                                @if ($row->cancel_reason)
                                    <p class="text-error-600 dark:text-error-500 mt-1">Batal: {{ $row->cancel_reason }}</p>
                                @endif
                                @if ($row->needsRefund())
                                    <p class="text-error-600 dark:text-error-500 mt-1 font-medium">Perlu refund {{ $rupiah($row->total) }}</p>
                                @elseif ($row->refunded_at)
                                    <p class="mt-1">Refund selesai {{ Tx::wib((string) $row->refunded_at) }} WIB</p>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                @if ($canUpdate)
                                    <div class="min-w-56 space-y-2" x-data="{ panel: null }">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            @if ($row->isPending())
                                                <button type="button" @click="panel = panel === 'pay' ? null : 'pay'" class="rounded-lg border border-gray-300 px-3 py-1.5 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400">Catat bayar</button>
                                            @endif
                                            @if ($row->status !== EventRegistration::CANCELLED)
                                                <button type="button" @click="panel = panel === 'cancel' ? null : 'cancel'" class="border-error-300 text-error-600 hover:bg-error-50 dark:border-error-500/40 dark:text-error-500 rounded-lg border px-3 py-1.5 text-theme-sm font-medium">Batalkan</button>
                                            @endif
                                            @if ($row->needsRefund())
                                                <form method="POST" action="{{ route('events.registrations.refund', [$event, $row]) }}" x-data
                                                    @submit.prevent="if (confirm('Dana sudah dikembalikan ke member? Transaksi ini tidak lagi dihitung sebagai pemasukan.')) $el.submit()">
                                                    @csrf
                                                    <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1.5 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400">Tandai sudah refund</button>
                                                </form>
                                            @endif
                                        </div>

                                        @if ($row->isPending())
                                            <form x-show="panel === 'pay'" x-cloak method="POST" action="{{ route('events.registrations.pay', [$event, $row]) }}" class="space-y-2">
                                                @csrf
                                                <select name="payment_method" aria-label="Metode pembayaran" class="{{ $control }} select-chevron">
                                                    @foreach (EventRegistration::OFFLINE_METHODS as $key => $label)
                                                        <option value="{{ $key }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="date" name="paid_at" value="{{ $today }}" max="{{ $today }}" required aria-label="Tanggal bayar" class="{{ $control }}" />
                                                <input type="text" name="notes" maxlength="300" placeholder="Catatan (opsional)" class="{{ $control }}" />
                                                <button type="submit" class="bg-brand-500 hover:bg-brand-600 h-10 w-full rounded-lg text-sm font-medium text-white">Simpan {{ $rupiah($row->total) }}</button>
                                            </form>
                                        @endif

                                        @if ($row->status !== EventRegistration::CANCELLED)
                                            <form x-show="panel === 'cancel'" x-cloak method="POST" action="{{ route('events.registrations.cancel', [$event, $row]) }}" class="space-y-2">
                                                @csrf
                                                <input type="text" name="reason" required minlength="5" maxlength="300" placeholder="Alasan (dikirim ke member)" class="{{ $control }}" />
                                                @if ($row->paid_at && $row->total > 0)
                                                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">Dana {{ $rupiah($row->total) }} dikembalikan manual, lalu tandai di tab Perlu refund.</p>
                                                @endif
                                                <button type="submit" class="bg-error-500 hover:bg-error-600 h-10 w-full rounded-lg text-sm font-medium text-white">Batalkan pendaftaran</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-theme-sm text-gray-500 dark:text-gray-400">Belum ada data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <div class="border-t border-gray-100 px-5 py-4 dark:border-gray-800">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
