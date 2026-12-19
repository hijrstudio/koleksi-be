<?php

namespace App\Notifications;

use App\Models\Member;
use App\Models\MemberDue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Konfirmasi ke member: iuran yang dibayar di luar website (transfer / tunai) sudah dicatat admin. */
class MembershipDuesRecorded extends Notification implements ShouldQueue
{
    use Queueable;

    private const METHODS = ['transfer' => 'transfer', 'cash' => 'tunai'];

    public function __construct(public readonly MemberDue $due) {}

    /** @return list<string> */
    public function via(Member $notifiable): array
    {
        return filled($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(Member $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Pembayaran iuran KOLEKSI periode '.$this->due->period_label.' diterima')
            ->greeting('Halo '.($notifiable->nama_panggilan ?: $notifiable->nama_lengkap).',')
            ->line($this->message())
            ->line('No. anggota: '.$notifiable->noLambungLabel().' · Invoice: '.$this->due->invoice_number);

        if ($until = $notifiable->paid_until?->translatedFormat('d F Y')) {
            $mail->line("Keanggotaan Anda aktif sampai {$until}.");
        }

        return $mail
            ->action('Buka Dasbor', config('membership.renewal_url'))
            ->line('Terima kasih telah menjadi bagian dari KOLEKSI.');
    }

    /** @return array<string, mixed> */
    public function toArray(Member $notifiable): array
    {
        return [
            'type' => 'membership.dues_recorded',
            'title' => 'Pembayaran iuran diterima',
            'message' => $this->message(),
            'action_url' => config('membership.renewal_url'),
        ];
    }

    private function message(): string
    {
        $method = self::METHODS[$this->due->payment_method] ?? $this->due->payment_method;
        $date = $this->due->paid_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y');

        return "Pembayaran iuran periode {$this->due->period_label} (Rp ".number_format($this->due->amount, 0, ',', '.').') '
            ."melalui {$method}".($date ? " pada {$date}" : '').' sudah kami terima dan catat.';
    }
}
