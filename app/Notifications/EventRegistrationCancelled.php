<?php

namespace App\Notifications;

use App\Models\EventRegistration;
use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pemberitahuan ke member: pendaftaran kegiatannya dibatalkan admin. */
class EventRegistrationCancelled extends Notification implements ShouldQueue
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
        $mail = (new MailMessage)
            ->subject('Pendaftaran '.$this->registration->event->translate('title', 'id').' dibatalkan')
            ->greeting('Halo '.($notifiable->nama_panggilan ?: $notifiable->nama_lengkap).',')
            ->line($this->message())
            ->line('Kode pendaftaran: '.$this->registration->code)
            ->line('Alasan: '.$this->registration->cancel_reason);

        if ($this->registration->needsRefund()) {
            $mail->line('Pengembalian dana diproses manual oleh pengurus.');
        }

        return $mail->action('Lihat Kegiatan Saya', EventRegistrationConfirmed::url());
    }

    /** @return array<string, mixed> */
    public function toArray(Member $notifiable): array
    {
        $event = $this->registration->event;

        return [
            'type' => 'event.registration_cancelled',
            'title' => 'Pendaftaran kegiatan dibatalkan',
            'message' => $this->message(),
            'action_url' => EventRegistrationConfirmed::url(),
            'event_slug' => $event->slug,
            'event_title' => $event->translate('title', 'id'),
            'event_title_en' => $event->translate('title', 'en'),
        ];
    }

    private function message(): string
    {
        return 'Pendaftaran Anda untuk '.$this->registration->event->translate('title', 'id').' dibatalkan oleh pengurus.';
    }
}
