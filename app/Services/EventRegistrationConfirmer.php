<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Payment;
use App\Notifications\EventRegistrationConfirmed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mengubah pendaftaran kegiatan menjadi terkonfirmasi. Dipisah dari EventRegistrationService karena juga dipanggil
 * PaymentService saat QRIS lunas. Selalu dijalankan di dalam transaksi database pemanggil.
 */
class EventRegistrationConfirmer
{
    /** QRIS lunas. Uang sudah masuk, jadi tetap dikonfirmasi walau terlambat; kasus janggal ditandai untuk admin. */
    public function confirmPaid(Payment $payment): void
    {
        $eventId = EventRegistration::query()->whereKey($payment->event_registration_id)->value('event_id');
        if (! $eventId) {
            Log::critical('Pembayaran kegiatan tanpa pendaftaran', ['ref' => $payment->merchant_ref]);

            return;
        }

        // Urutan kunci sama dengan EventRegistrationService: kegiatan dulu, baru pendaftaran
        $event = Event::query()->lockForUpdate()->findOrFail($eventId);
        $registration = EventRegistration::query()->lockForUpdate()->findOrFail($payment->event_registration_id);

        if (! $registration->isPending()) {
            $this->flagUnexpected($registration, $payment);

            return;
        }

        $left = $event->seatsLeft($registration->id);

        $this->confirm($registration, 'online', $payment->paid_at, [
            'notes' => $left !== null && $left < $registration->persons
                ? 'Dibayar setelah QR kedaluwarsa dan kuota sudah terisi: jumlah peserta melebihi kuota.'
                : null,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    public function confirm(EventRegistration $registration, string $method, ?Carbon $paidAt, array $extra = []): void
    {
        $registration->update([
            'status' => EventRegistration::CONFIRMED,
            'payment_method' => $method,
            'paid_at' => $paidAt,
            'confirmed_at' => now(),
            'held_until' => null,
            ...$extra,
        ]);

        DB::afterCommit(fn () => $registration->member->notify(new EventRegistrationConfirmed($registration)));
    }

    /** Uang masuk untuk pendaftaran yang sudah lunas / dibatalkan → perlu dikembalikan admin. */
    private function flagUnexpected(EventRegistration $registration, Payment $payment): void
    {
        $cancelled = $registration->status === EventRegistration::CANCELLED;
        $reason = $cancelled
            ? 'Pembayaran masuk setelah pendaftaran dibatalkan. Perlu refund manual.'
            : 'Pembayaran ganda: pendaftaran kegiatan sudah lunas sebelumnya. Perlu refund manual.';

        $payment->forceFill(['failure_reason' => $reason])->save();

        if ($cancelled && $registration->paid_at === null) {
            $registration->update(['payment_method' => 'online', 'paid_at' => $payment->paid_at, 'notes' => $reason]);
        } else {
            $registration->update(['notes' => $reason.' Ref: '.$payment->merchant_ref]);
        }

        Log::critical($reason, ['ref' => $payment->merchant_ref, 'code' => $registration->code]);
    }
}
