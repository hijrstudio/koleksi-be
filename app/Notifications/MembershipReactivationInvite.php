<?php

namespace App\Notifications;

use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ajakan daftar ulang untuk anggota yang sudah tidak aktif tapi belum pernah diberi tahu — mis. data hasil impor
 * yang masa aktifnya sudah habis sebelum diimpor (tidak pernah mengalami perubahan aktif → tidak aktif, jadi tidak
 * menerima MembershipExpired). Dikirim sekali lewat `members:send-reactivation-invites`.
 *
 * Nominal tagihan sengaja tidak ditulis (tunggakan / pemutihan berbeda per anggota): anggota melihatnya di Dasbor.
 */
class MembershipReactivationInvite extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(Member $notifiable): array
    {
        return filled($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(Member $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Ayo aktifkan kembali keanggotaan KOLEKSI Anda')
            ->greeting('Halo '.($notifiable->nama_panggilan ?: $notifiable->nama_lengkap).',')
            ->line($this->message($notifiable))
            ->line('Daftar ulang kini bisa dilakukan sendiri di website KOLEKSI: masuk ke Dasbor, lalu bayar iuran dengan QRIS. Tagihan Anda tampil di Dasbor.')
            ->action('Daftar Ulang', config('membership.renewal_url'))
            ->line('Masuk dengan alamat e-mail ini. Lupa atau belum pernah mengatur kata sandi? Buka '.config('membership.forgot_password_url').' untuk membuat kata sandi baru.')
            ->line('Terima kasih telah menjadi bagian dari Komunitas Mobil Elektrik Indonesia.');
    }

    /** @return array<string, mixed> */
    public function toArray(Member $notifiable): array
    {
        return [
            'type' => 'membership.expired',
            'title' => 'Keanggotaan tidak aktif',
            'message' => $this->message($notifiable),
            'action_url' => config('membership.renewal_url'),
        ];
    }

    private function message(Member $member): string
    {
        $until = $member->paid_until?->translatedFormat('d F Y');

        return "Keanggotaan KOLEKSI Anda ({$member->noLambungLabel()}) saat ini tidak aktif"
            .($until ? " karena periode iuran terakhir berakhir pada {$until}." : '.');
    }
}
