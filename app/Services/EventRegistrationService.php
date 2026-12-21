<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\EventRegistrationCancelled;
use App\Payments\PaymentService;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran kegiatan: member mendaftarkan dirinya & keluarga, total dihitung server, dibayar dengan satu QRIS.
 *
 * Kursi ditahan selama QR berlaku (+ jeda singkat), lalu lepas sendiri. Satu member hanya punya satu pendaftaran
 * yang belum dibayar per kegiatan: mendaftar ulang menggantikannya. Setelah lunas boleh mendaftar lagi (tambah peserta).
 */
class EventRegistrationService
{
    public const MAX_PARTICIPANTS = 20;

    /** Batas nominal satu transaksi QRIS. */
    public const MAX_QRIS_AMOUNT = 10_000_000;

    /** Kursi ditahan sebentar saat QR sedang dibuat. */
    private const CREATE_HOLD_MINUTES = 3;

    /** Jeda setelah QR kedaluwarsa: pembayaran di detik terakhir masih sempat terbaca. */
    private const EXPIRY_GRACE_MINUTES = 2;

    public function __construct(private PaymentService $payments, private EventRegistrationConfirmer $confirmer) {}

    /**
     * @param  array{phone: string, participants: list<array{name: string, age?: ?int, shirt_size?: ?string}>}  $data
     * @return array{registration: EventRegistration, payment: ?Payment} payment null = gratis, langsung terkonfirmasi
     */
    public function register(Event $event, Member $member, array $data): array
    {
        return $this->locked($member, function () use ($event, $member, $data) {
            $this->assertOpen($event);

            $participants = array_map(fn (array $p) => $this->participant($event, $p), array_values($data['participants']));
            $total = (int) array_sum(array_column($participants, 'price'));
            if ($total > self::MAX_QRIS_AMOUNT) {
                throw ValidationException::withMessages(['participants' => 'Total melebihi batas QRIS Rp '
                    .number_format(self::MAX_QRIS_AMOUNT, 0, ',', '.').' per transaksi. Daftarkan sebagian peserta dulu, lalu daftar lagi untuk sisanya.']);
            }

            $this->replacePending($event, $member);

            $registration = DB::transaction(function () use ($event, $member, $data, $participants, $total) {
                $this->assertSeats($event, count($participants));

                $registration = EventRegistration::create([
                    'event_id' => $event->id,
                    'member_id' => $member->id,
                    'code' => sprintf('KGT%05d-%s', $event->id, Str::upper(Str::random(8))),
                    'status' => EventRegistration::PENDING,
                    'phone' => $data['phone'],
                    'persons' => count($participants),
                    'total' => $total,
                    'held_until' => now()->addMinutes(self::CREATE_HOLD_MINUTES),
                ]);
                $registration->participants()->createMany($participants);

                if ($total === 0) {
                    $this->confirmer->confirm($registration, 'free', null);
                }

                return $registration;
            });

            return [
                'registration' => $registration,
                'payment' => $total > 0 ? $this->issueQr($registration) : null,
            ];
        });
    }

    /** Lanjutkan pembayaran: QR yang masih berlaku dipakai ulang, kalau sudah habis dibuatkan yang baru. */
    public function pay(EventRegistration $registration): Payment
    {
        return $this->locked($registration->member, function () use ($registration) {
            $registration->refresh();
            if (! $registration->isPending()) {
                throw ValidationException::withMessages(['payment' => $registration->status === EventRegistration::CONFIRMED
                    ? 'Pendaftaran ini sudah lunas.' : 'Pendaftaran ini sudah dibatalkan.']);
            }
            $this->assertOpen($registration->event);

            DB::transaction(function () use ($registration) {
                $this->assertSeats($registration->event, $registration->persons, $registration->id);
                $registration->update(['held_until' => now()->addMinutes(self::CREATE_HOLD_MINUTES)]);
            });

            return $this->issueQr($registration);
        });
    }

    /**
     * Admin mencatat pembayaran transfer / tunai untuk pendaftaran yang belum dibayar.
     *
     * @param  array{payment_method: string, paid_at: string, notes?: ?string}  $data
     */
    public function recordOffline(EventRegistration $registration, array $data, User $admin): void
    {
        $this->locked($registration->member, function () use ($registration, $data, $admin) {
            $this->closeQris($registration, 'Dibayar di luar website');

            DB::transaction(function () use ($registration, $data, $admin) {
                $this->assertSeats($registration->event, $registration->persons, $registration->id);
                $registration = EventRegistration::query()->lockForUpdate()->findOrFail($registration->id);
                if (! $registration->isPending()) {
                    throw ValidationException::withMessages(['registration' => 'Pendaftaran ini sudah lunas atau dibatalkan.']);
                }

                // Hari ini → jam sekarang; tanggal lampau → pukul 12.00 WIB. Kolom datetime disimpan dalam UTC.
                $date = Carbon::parse($data['paid_at'], Event::TZ);
                $paidAt = $date->isSameDay(now(Event::TZ)) ? now() : $date->setTime(12, 0)->utc();

                $this->confirmer->confirm($registration, $data['payment_method'], $paidAt, [
                    'recorded_by' => $admin->id,
                    'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                ]);
            });
        });
    }

    /** Pembatalan oleh admin. Yang sudah lunas dikembalikan manual, lalu ditandai lewat markRefunded. */
    public function cancel(EventRegistration $registration, string $reason, User $admin): void
    {
        $this->locked($registration->member, function () use ($registration, $reason, $admin) {
            if ($registration->isPending()) {
                $this->closeQris($registration, 'Pendaftaran dibatalkan admin');
            }

            DB::transaction(function () use ($registration, $reason, $admin) {
                $registration = EventRegistration::query()->lockForUpdate()->findOrFail($registration->id);
                if ($registration->status === EventRegistration::CANCELLED) {
                    throw ValidationException::withMessages(['registration' => 'Pendaftaran ini sudah dibatalkan.']);
                }

                $registration->update([
                    'status' => EventRegistration::CANCELLED,
                    'held_until' => null,
                    'cancelled_at' => now(),
                    'cancelled_by' => $admin->id,
                    'cancel_reason' => trim($reason),
                ]);

                DB::afterCommit(fn () => $registration->member->notify(new EventRegistrationCancelled($registration)));
            });
        });
    }

    /** Uang sudah dikembalikan manual oleh admin → tidak lagi dihitung sebagai pemasukan di Laporan Transaksi. */
    public function markRefunded(EventRegistration $registration, User $admin): void
    {
        DB::transaction(function () use ($registration, $admin) {
            $registration = EventRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            if (! $registration->needsRefund()) {
                throw ValidationException::withMessages(['registration' => 'Pendaftaran ini tidak perlu refund.']);
            }

            $registration->update(['refunded_at' => now()]);
            $registration->payments()->where('status', Payment::SUCCESS)->get()->each->update([
                'status' => Payment::REFUNDED,
                'failure_reason' => 'Dikembalikan manual, ditandai oleh '.$admin->name,
            ]);
        });
    }

    /**
     * Kategori & harga peserta ditentukan server dari usia (per tanggal mulai kegiatan). Tanpa usia = dewasa.
     *
     * @param  array{name: string, age?: ?int, shirt_size?: ?string}  $input
     * @return array{name: string, category: string, age: ?int, price: int, shirt_size: ?string}
     */
    private function participant(Event $event, array $input): array
    {
        $age = isset($input['age']) ? (int) $input['age'] : null;
        $category = $event->participantCategory($age);

        return [
            'name' => Str::squish($input['name']),
            'category' => $category,
            'age' => in_array($category, [EventParticipant::ADULT, EventParticipant::GENERAL], true) ? null : $age,
            'price' => $event->priceFor($category),
            'shirt_size' => $event->shirt_size_enabled ? ($input['shirt_size'] ?? null) : null,
        ];
    }

    private function assertOpen(Event $event): void
    {
        if (! $event->isRegistrationOpen()) {
            throw ValidationException::withMessages(['event' => 'Pendaftaran kegiatan ini sudah ditutup.']);
        }
    }

    /** Mengunci baris kegiatan, supaya dua pendaftar bersamaan tidak melewati kuota. Dipanggil di dalam transaksi. */
    private function assertSeats(Event $event, int $persons, ?int $exceptRegistration = null): void
    {
        $left = Event::query()->lockForUpdate()->findOrFail($event->id)->seatsLeft($exceptRegistration);

        if ($left !== null && $left < $persons) {
            throw ValidationException::withMessages(['quota' => $left > 0
                ? "Sisa kuota hanya {$left} orang." : 'Kuota kegiatan ini sudah penuh.']);
        }
    }

    private function replacePending(Event $event, Member $member): void
    {
        $pending = EventRegistration::query()->where('event_id', $event->id)->where('member_id', $member->id)
            ->where('status', EventRegistration::PENDING)->get();

        foreach ($pending as $old) {
            $this->closeQris($old, 'Diganti pendaftaran baru');
            $old->update([
                'status' => EventRegistration::CANCELLED,
                'held_until' => null,
                'cancelled_at' => now(),
                'cancel_reason' => 'Diganti pendaftaran baru',
            ]);
        }
    }

    /** Tutup QR yang masih terbuka; kalau ternyata sudah dibayar, hentikan. */
    private function closeQris(EventRegistration $registration, string $reason): void
    {
        foreach ($registration->payments()->pending()->get() as $payment) {
            if ($this->payments->close($payment, $reason)->status === Payment::SUCCESS) {
                throw ValidationException::withMessages(['payment' => 'Pendaftaran ini ternyata sudah dibayar lewat QRIS. Muat ulang halaman.']);
            }
        }
    }

    private function issueQr(EventRegistration $registration): Payment
    {
        try {
            $payment = $this->payments->checkoutEvent($registration);
        } catch (ValidationException $e) {
            // Gagal membuat QR → lepas kursinya (pendaftaran yang ternyata lunas tidak disentuh)
            EventRegistration::query()->whereKey($registration->id)->where('status', EventRegistration::PENDING)->update(['held_until' => null]);

            throw $e;
        }

        $registration->update([
            'held_until' => ($payment->expired_at ?? now()->addMinutes(5))->copy()->addMinutes(self::EXPIRY_GRACE_MINUTES),
        ]);

        return $payment;
    }

    private function locked(Member $member, Closure $callback): mixed
    {
        try {
            return Cache::lock("events:registration:{$member->id}", 60)->block(10, $callback);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['payment' => 'Pendaftaran sedang diproses. Coba lagi sebentar.']);
        }
    }
}
