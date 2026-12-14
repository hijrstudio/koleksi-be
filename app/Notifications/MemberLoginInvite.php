<?php

namespace App\Notifications;

use App\Models\Member;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * E-mail Blast Login: data masuk MyProfile (e-mail + kata sandi sementara) untuk anggota hasil impor.
 *
 * Sengaja TIDAK ShouldQueue & hanya kanal mail: dikirim langsung (notifyNow) oleh job SendMemberLoginInvite, supaya
 * kata sandi tidak ikut terserialisasi ke antrian atau tersimpan di tabel notifikasi.
 */
class MemberLoginInvite extends Notification
{
    public function __construct(private readonly string $password) {}

    /** @return list<string> */
    public function via(Member $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Member $notifiable): MailMessage
    {
        $name = $notifiable->nama_panggilan ?: $notifiable->nama_lengkap;

        return (new MailMessage)
            ->subject('Data login MyProfile KOLEKSI Anda')
            ->greeting('Halo '.$name.',')
            ->line('Akun MyProfile Anda sebagai anggota KOLEKSI dengan No. anggota '.$notifiable->noLambungLabel()
                .' kini sudah bisa diakses. Di MyProfile, Anda dapat melihat dan memperbarui data keanggotaan Anda.')
            ->line('Gunakan data berikut untuk masuk:')
            ->line($this->credentials((string) $notifiable->email))
            ->action('Masuk ke MyProfile', config('membership.login_invite_url'))
            ->line('Password di atas dibuat otomatis oleh sistem. Demi keamanan akun Anda, segera ganti password setelah masuk pertama kali dan jangan bagikan kepada siapa pun.')
            ->line('Sampai jumpa di kegiatan KOLEKSI!');
    }

    /** Kotak Username / Password (HTML dengan style inline supaya rapi di semua klien e-mail). */
    private function credentials(string $email): HtmlString
    {
        $label = 'padding:4px 24px 4px 0;color:#6b7280;font-size:15px;white-space:nowrap;';
        $value = 'padding:4px 0;color:#111827;font-size:16px;font-weight:700;';

        return new HtmlString(
            '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;border-radius:8px;margin:4px 0 8px;">'
            .'<tr><td style="padding:16px 20px;"><table role="presentation" cellpadding="0" cellspacing="0">'
            .'<tr><td style="'.$label.'">Username</td><td style="'.$value.'word-break:break-all;">'.e($email).'</td></tr>'
            .'<tr><td style="'.$label.'">Password</td><td style="'.$value.'font-family:Menlo,Consolas,monospace;letter-spacing:1px;">'.e($this->password).'</td></tr>'
            .'</table></td></tr></table>'
        );
    }
}
