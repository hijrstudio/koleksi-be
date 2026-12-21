<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventRegistration;
use App\Services\EventRegistrationService;
use App\Services\TransactionReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CMS → Kegiatan → Event → Peserta: daftar pendaftar, rekap, ekspor, pembayaran offline, pembatalan & refund. */
class EventRegistrationController extends Controller
{
    private const PER_PAGE = 20;

    public const STATUSES = [
        'confirmed' => 'Terkonfirmasi',
        'pending' => 'Belum dibayar',
        'cancelled' => 'Dibatalkan',
        'refund' => 'Perlu refund',
    ];

    public const METHODS = ['online' => 'QRIS', 'free' => 'Gratis'] + EventRegistration::OFFLINE_METHODS;

    public function __construct(private EventRegistrationService $registrations) {}

    public function index(Request $request, Event $event): View
    {
        Gate::authorize('event-registrations.view');

        $status = $this->status($request);
        $search = $request->string('search')->trim()->toString();

        $rows = $this->query($event, $status, $search)
            ->with(['participants', 'member:id,no_lambung,nama_lengkap,deleted_at', 'recorder:id,name',
                'payments' => fn ($q) => $q->latest('id')->select(['id', 'event_registration_id', 'merchant_ref', 'status', 'failure_reason'])])
            ->latest('id')->paginate(self::PER_PAGE)->withQueryString();

        $counts = collect(array_keys(self::STATUSES))
            ->mapWithKeys(fn (string $s) => [$s => $this->query($event, $s, '')->count()]);

        return view('pages.cms.events.registrations', [
            'title' => 'Peserta Kegiatan',
            'event' => $event,
            'rows' => $rows,
            'currentStatus' => $status,
            'counts' => $counts,
            'recap' => $this->recap($event),
        ]);
    }

    /** CSV satu baris per peserta (UTF-8 + BOM supaya rapi di Excel), mengikuti filter yang aktif. */
    public function export(Request $request, Event $event): StreamedResponse
    {
        Gate::authorize('event-registrations.export');

        $query = $this->query($event, $this->status($request), $request->string('search')->trim()->toString())
            ->with(['participants', 'member:id,no_lambung,nama_lengkap,deleted_at']);
        $name = 'peserta-'.$event->slug.'-'.now(Event::TZ)->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode', 'Status', 'No. Lambung', 'Pendaftar', 'No. HP', 'Nama Peserta', 'Kategori', 'Usia', 'Ukuran Kaos', 'Harga', 'Metode', 'Tanggal Bayar (WIB)', 'Refund (WIB)']);

            $query->orderBy('id')->chunk(200, function (Collection $rows) use ($out) {
                foreach ($rows as $row) {
                    foreach ($row->participants as $p) {
                        fputcsv($out, array_map([TransactionController::class, 'csvSafe'], [
                            $row->code,
                            $row->needsRefund() ? self::STATUSES['refund'] : self::STATUSES[$row->status],
                            $row->member?->noLambungLabel(),
                            $row->member?->nama_lengkap,
                            $row->phone,
                            $p->name,
                            EventParticipant::LABELS[$p->category] ?? $p->category,
                            $p->age,
                            $p->shirt_size,
                            $p->price,
                            self::METHODS[$row->payment_method] ?? '',
                            $row->paid_at ? TransactionController::wib((string) $row->paid_at) : '',
                            $row->refunded_at ? TransactionController::wib((string) $row->refunded_at) : '',
                        ]));
                    }
                }
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Catat pembayaran transfer / tunai. */
    public function pay(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        Gate::authorize('event-registrations.update');

        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(EventRegistration::OFFLINE_METHODS))],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(TransactionReport::TZ)->toDateString()],
            'notes' => ['nullable', 'string', 'max:300'],
        ], ['paid_at.before_or_equal' => 'Tanggal bayar tidak boleh setelah hari ini.'], ['payment_method' => 'metode', 'paid_at' => 'tanggal bayar', 'notes' => 'catatan']);

        $this->registrations->recordOffline($registration, $data, $request->user());

        return back()->with('success', "Pembayaran {$registration->code} dicatat.");
    }

    public function cancel(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        Gate::authorize('event-registrations.update');

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'alasan']);

        $this->registrations->cancel($registration, $data['reason'], $request->user());

        return back()->with('success', "Pendaftaran {$registration->code} dibatalkan.");
    }

    public function refund(Request $request, Event $event, EventRegistration $registration): RedirectResponse
    {
        Gate::authorize('event-registrations.update');

        $this->registrations->markRefunded($registration, $request->user());

        return back()->with('success', "Refund {$registration->code} ditandai selesai.");
    }

    private function status(Request $request): string
    {
        $status = (string) $request->query('status', EventRegistration::CONFIRMED);

        return array_key_exists($status, self::STATUSES) ? $status : EventRegistration::CONFIRMED;
    }

    private function query(Event $event, string $status, string $search): Builder
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return EventRegistration::query()->where('event_id', $event->id)
            ->when(
                $status === 'refund',
                fn (Builder $q) => $q->where('status', EventRegistration::CANCELLED)->where('total', '>', 0)
                    ->whereNotNull('paid_at')->whereNull('refunded_at'),
                fn (Builder $q) => $q->where('status', $status),
            )
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('code', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhereHas('member', fn (Builder $m) => $m->where('nama_lengkap', 'like', $like))
                ->orWhereHas('participants', fn (Builder $p) => $p->where('name', 'like', $like))));
    }

    /**
     * Rekap peserta terkonfirmasi: jumlah per kategori & ukuran kaos, total uang masuk.
     *
     * @return array{persons: int, income: int, categories: array<string, int>, shirts: array<string, int>}
     */
    private function recap(Event $event): array
    {
        $confirmed = $event->registrations()->where('status', EventRegistration::CONFIRMED);
        $participants = fn () => EventParticipant::query()
            ->whereIn('event_registration_id', (clone $confirmed)->select('id'));

        $categories = $participants()->selectRaw('category, COUNT(*) as c')->groupBy('category')->pluck('c', 'category');
        $shirts = $participants()->whereNotNull('shirt_size')->selectRaw('shirt_size, COUNT(*) as c')->groupBy('shirt_size')->pluck('c', 'shirt_size');

        return [
            'persons' => (int) (clone $confirmed)->sum('persons'),
            'income' => (int) (clone $confirmed)->sum('total'),
            // Kategori yang tidak dipakai jenis harga kegiatan ini hanya tampil kalau ada isinya (jenis harga pernah diganti)
            'categories' => collect(EventParticipant::LABELS)->map(fn ($label, $key) => (int) ($categories[$key] ?? 0))
                ->filter(fn (int $n, string $key) => $n > 0 || $event->price_by_age === ($key !== EventParticipant::GENERAL))->all(),
            'shirts' => collect(EventParticipant::SHIRT_SIZES)->mapWithKeys(fn ($s) => [$s => (int) ($shirts[$s] ?? 0)])->filter()->all(),
        ];
    }
}
