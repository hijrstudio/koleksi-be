<?php

namespace App\Notifications;

use App\Models\EventParticipant;
use App\Models\EventRegistration;
use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Konfirmasi ke member: pendaftaran kegiatan sudah lunas (atau gratis). */
class EventRegistrationConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly EventRegistration $registration) {}

    /** @return list<string> */
    public function via(Member $notifiable): array
    {
        return filled($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(Member $notifiable): MailMessage
    {
        $event = $this->registration->event;
        $mail = (new MailMessage)
            ->subject('Pendaftaran '.$event->translate('title', 'id').' berhasil')
            ->greeting('Halo '.($notifiable->nama_panggilan ?: $notifiable->nama_lengkap).',')
            ->line($this->message())
            ->line('Kode pendaftaran: '.$this->registration->code)
            ->line('Tanggal: '.$event->start_date->translatedFormat('d F Y').' · Lokasi: '.$event->location)
            ->line('Peserta: '.$this->registration->participants
                ->map(fn (EventParticipant $p) => $p->category === EventParticipant::GENERAL
                    ? $p->name : $p->name.' ('.EventParticipant::LABELS[$p->category].')')->implode(', '));

        if ($this->registration->total > 0) {
            $mail->line('Total dibayar: Rp '.number_format($this->registration->total, 0, ',', '.'));
        }

        return $mail
            ->action('Lihat Kegiatan Saya', self::url())
            ->line('Terima kasih telah menjadi bagian dari KOLEKSI.');
    }

    /** @return array<string, mixed> */
    public function toArray(Member $notifiable): array
    {
        $event = $this->registration->event;

        return [
            'type' => 'event.registration_confirmed',
            'title' => 'Pendaftaran kegiatan berhasil',
            'message' => $this->message(),
            'action_url' => self::url(),
            'event_slug' => $event->slug,
            'event_title' => $event->translate('title', 'id'),
            'event_title_en' => $event->translate('title', 'en'),
        ];
    }

    private function message(): string
    {
        return 'Pendaftaran Anda untuk '.$this->registration->event->translate('title', 'id')
            ." ({$this->registration->persons} orang) sudah terkonfirmasi.";
    }

    public static function url(): string
    {
        return rtrim((string) config('mail.site_url'), '/').'/dasbor/kegiatan';
    }
}
