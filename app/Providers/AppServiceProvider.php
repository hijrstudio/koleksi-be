<?php

namespace App\Providers;

use App\Models\GuideArticle;
use App\Models\News;
use App\Models\User;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Gateways\FakeGateway;
use App\Payments\Gateways\YoduGateway;
use App\Policies\RolePolicy;
use App\Services\PointService;
use App\Support\ContentImages;
use App\Support\RichTextSanitizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Config sanitizer cukup dibangun sekali per request.
        // <img> di rich text hanya boleh dari folder gambar konten milik aplikasi.
        $this->app->singleton(RichTextSanitizer::class, fn () => new RichTextSanitizer(ContentImages::baseUrls()));

        // Gateway pembayaran iuran: PAYMENT_DRIVER=yodu (sandbox/production) | fake (simulasi lokal)
        $this->app->bind(PaymentGateway::class, function () {
            if (config('yodu.driver') === 'fake') {
                if ($this->app->isProduction()) {
                    throw new RuntimeException('PAYMENT_DRIVER=fake tidak boleh dipakai di production.');
                }

                return new FakeGateway(config('yodu'));
            }

            return new YoduGateway(config('yodu'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS in production
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Poin penulis (papan peringkat): berita / artikel dengan penulis member yang terbit
        foreach (['news' => News::class, 'article' => GuideArticle::class] as $type => $model) {
            $model::saved(fn ($content) => app(PointService::class)->syncAuthor($type, $content));
            $model::deleted(fn ($content) => app(PointService::class)->syncAuthor($type, $content, deleted: true));
        }

        // Role milik package Spatie: tidak ikut auto-discovery policy
        Gate::policy(Role::class, RolePolicy::class);

        // super-admin boleh melakukan semua aksi tanpa perlu diberi permission satu per satu
        Gate::before(fn (User $user) => $user->hasRole('super-admin') ? true : null);

        // Ganti kata sandi: kunci terpisah dari throttle umum grup member (throttle:120,1) supaya tidak dihitung dobel.
        // Salah "kata sandi saat ini" dibatasi lagi di UpdateMemberPasswordRequest (5x / 15 menit).
        RateLimiter::for('member-password', fn (Request $request) => Limit::perMinute(10)
            ->by('member-password:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Pembayaran iuran — kunci sendiri (tidak dobel dengan throttle umum grup member).
        // Polling FE tiap 4 detik = 15/menit; 60 memberi ruang untuk beberapa tab.
        RateLimiter::for('member-payment-create', fn (Request $request) => Limit::perMinute(10)
            ->by('member-payment-create:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('member-payment-status', fn (Request $request) => Limit::perMinute(60)
            ->by('member-payment-status:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Pendaftaran member (publik, per IP pengunjung yang diteruskan FE). Batas harian menahan spam pendaftaran palsu.
        RateLimiter::for('member-registration', fn (Request $request) => [
            Limit::perMinute(5)->by('member-registration:m:'.$request->ip()),
            Limit::perDay(20)->by('member-registration:d:'.$request->ip()),
        ]);
        RateLimiter::for('member-registration-resend', fn (Request $request) => Limit::perHour(10)
            ->by('member-registration-resend:'.$request->ip()));
        // Halaman bayar iuran pendaftaran (belum login): per pendaftar (ID di token) DAN per IP, supaya satu pendaftar
        // tidak menghabiskan kuota IP bersama (kantor / NAT) dan satu IP tidak bisa mencoba banyak token.
        $registrant = fn (Request $request) => strtok((string) $request->input('token'), '.') ?: 'x';
        RateLimiter::for('registration-payment-create', fn (Request $request) => [
            Limit::perMinute(10)->by('registration-payment-create:m:'.$registrant($request)),
            Limit::perMinute(30)->by('registration-payment-create:ip:'.$request->ip()),
        ]);
        RateLimiter::for('registration-payment-status', fn (Request $request) => [
            Limit::perMinute(60)->by('registration-payment-status:m:'.$registrant($request)),
            Limit::perMinute(240)->by('registration-payment-status:ip:'.$request->ip()),
        ]);
        // Lupa kata sandi (publik, per IP pengunjung yang diteruskan FE). Batas per e-mail ada di controller.
        RateLimiter::for('member-password-reset', fn (Request $request) => [
            Limit::perMinute(10)->by('member-password-reset:m:'.$request->ip()),
            Limit::perHour(30)->by('member-password-reset:h:'.$request->ip()),
        ]);
        // Callback gateway (publik): per IP pengirim
        // Forum: per member. Diskusi dibatasi per jam & per hari (anti spam), komentar per menit & per hari.
        $forumMember = fn (Request $request) => (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
        RateLimiter::for('forum-discussion', fn (Request $request) => [
            Limit::perHour(5)->by('forum-discussion:h:'.$forumMember($request)),
            Limit::perDay(15)->by('forum-discussion:d:'.$forumMember($request)),
        ]);
        RateLimiter::for('forum-comment', fn (Request $request) => [
            Limit::perMinute(6)->by('forum-comment:m:'.$forumMember($request)),
            Limit::perDay(200)->by('forum-comment:d:'.$forumMember($request)),
        ]);
        RateLimiter::for('member-bookmark', fn (Request $request) => Limit::perMinute(30)->by('member-bookmark:'.$forumMember($request)));
        // Pencarian publik: per IP (Next.js meneruskan IP pengunjung sebagai X-Forwarded-For)
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by('search:'.$request->ip()));
        RateLimiter::for('member-points', fn (Request $request) => Limit::perMinute(60)->by('member-points:'.$forumMember($request)));
        RateLimiter::for('forum-poll-vote', fn (Request $request) => Limit::perMinute(20)->by('forum-poll-vote:'.$forumMember($request)));
        RateLimiter::for('forum-rating', fn (Request $request) => Limit::perMinute(20)->by('forum-rating:'.$forumMember($request)));

        RateLimiter::for('payment-callback', fn (Request $request) => Limit::perMinute(120)->by('payment-callback:'.$request->ip()));
    }
}
