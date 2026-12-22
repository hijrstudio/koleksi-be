<?php

use App\Http\Controllers\Api\AboutController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventVideoController;
use App\Http\Controllers\Api\EvGarageController;
use App\Http\Controllers\Api\GalleryAlbumController;
use App\Http\Controllers\Api\GuideArticleController;
use App\Http\Controllers\Api\GuideInfographicController;
use App\Http\Controllers\Api\GuidePlaybookController;
use App\Http\Controllers\Api\GuideRegulationController;
use App\Http\Controllers\Api\GuideVideoController;
use App\Http\Controllers\Api\HeroBannerController;
use App\Http\Controllers\Api\InstagramPostController;
use App\Http\Controllers\Api\LatestEventController;
use App\Http\Controllers\Api\LatestGuideController;
use App\Http\Controllers\Api\LatestNewsController;
use App\Http\Controllers\Api\LegalPageController;
use App\Http\Controllers\Api\Member\AuthController as MemberAuthController;
use App\Http\Controllers\Api\Member\BookmarkController as MemberBookmarkController;
use App\Http\Controllers\Api\Member\EventRegistrationController;
use App\Http\Controllers\Api\Member\ForumController as MemberForumController;
use App\Http\Controllers\Api\Member\ForumPollController as MemberForumPollController;
use App\Http\Controllers\Api\Member\IuranPaymentController;
use App\Http\Controllers\Api\Member\MemberDirectoryController;
use App\Http\Controllers\Api\Member\NotificationController as MemberNotificationController;
use App\Http\Controllers\Api\Member\PasswordController as MemberPasswordController;
use App\Http\Controllers\Api\Member\PasswordResetController as MemberPasswordResetController;
use App\Http\Controllers\Api\Member\PlaybookController as MemberPlaybookController;
use App\Http\Controllers\Api\Member\PointController as MemberPointController;
use App\Http\Controllers\Api\Member\ProfileController as MemberProfileController;
use App\Http\Controllers\Api\MemberRegistrationController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\PartnerController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\RegistrationPaymentController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SiteSettingsController;
use App\Http\Controllers\Api\SpkluOperatorController;
use App\Http\Controllers\Api\SponsorController;
use App\Http\Controllers\Api\VehicleBrandController;
use App\Http\Controllers\Api\Webhook\FakePaymentController;
use App\Http\Controllers\Api\Webhook\YoduCallbackController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('api.auth.login');

    Route::middleware(['auth:sanctum', 'role:'.implode('|', User::CMS_ROLES)])->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    });
});

/*
| API publik untuk frontend (Next.js) — wajib header `Authorization: Bearer {FRONTEND_API_TOKEN}`.
| Semua request datang dari server Next.js (satu IP), jadi batas throttle dibuat longgar:
| yang dibatasi adalah total trafik FE (termasuk hitung view per pengunjung), bukan per pengunjung.
*/
Route::prefix('v1')->middleware(['frontend.token', 'throttle:600,1'])->group(function () {
    Route::get('/hero-banners', [HeroBannerController::class, 'index'])->name('api.v1.hero-banners.index');
    Route::get('/guides/latest', LatestGuideController::class)->name('api.v1.guides.latest');
    Route::get('/news/latest', LatestNewsController::class)->name('api.v1.news.latest');
    Route::get('/events/latest', LatestEventController::class)->name('api.v1.events.latest');
    Route::get('/events', [EventController::class, 'index'])->name('api.v1.events.index');
    Route::get('/events/categories', [EventController::class, 'categories'])->name('api.v1.events.categories');
    Route::get('/events/calendar', [EventController::class, 'calendar'])->name('api.v1.events.calendar');
    // /events/latest, /events/categories & /events/calendar didaftarkan lebih dulu, jadi tidak tertangkap sebagai {slug}
    Route::get('/events/{slug}', [EventController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('api.v1.events.show');
    // Bukan /events/videos supaya tidak bentrok dengan slug kegiatan
    Route::get('/event-videos', [EventVideoController::class, 'index'])->name('api.v1.event-videos.index');
    Route::get('/partners', [PartnerController::class, 'index'])->name('api.v1.partners.index');
    Route::get('/sponsors', [SponsorController::class, 'index'])->name('api.v1.sponsors.index');
    Route::get('/about', AboutController::class)->name('api.v1.about');
    Route::get('/site-settings', SiteSettingsController::class)->name('api.v1.site-settings');
    Route::get('/instagram-posts', InstagramPostController::class)->name('api.v1.instagram-posts');
    Route::get('/legal-pages/{slug}', LegalPageController::class)->where('slug', '[a-z-]+')->name('api.v1.legal-pages.show');

    Route::prefix('ev-garage')->name('api.v1.ev-garage.')->controller(EvGarageController::class)->group(function () {
        Route::get('/brands', 'brands')->name('brands');
        Route::get('/vehicles', 'vehicles')->name('vehicles');
    });

    Route::prefix('spklu-operators')->name('api.v1.spklu-operators.')->controller(SpkluOperatorController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/brands', 'brands')->name('brands');
    });

    // /news/latest (di atas) didaftarkan lebih dulu, jadi tidak tertangkap sebagai {slug}
    // Pencarian website (berita, artikel, kegiatan, video edukasi)
    Route::get('/search', SearchController::class)->middleware('throttle:search')->name('api.v1.search');
    Route::get('/news', [NewsController::class, 'index'])->name('api.v1.news.index');
    Route::get('/news/{slug}', [NewsController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('api.v1.news.show');

    Route::prefix('guides/articles')->name('api.v1.guides.articles.')->controller(GuideArticleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/categories', 'categories')->name('categories');
        Route::get('/popular', 'popular')->name('popular');
        Route::get('/{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('show');
        Route::put('/{slug}/view', 'view')->where('slug', '[a-z0-9-]+')->name('view');
    });

    Route::prefix('guides/videos')->name('api.v1.guides.videos.')->controller(GuideVideoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/categories', 'categories')->name('categories');
    });

    Route::get('/gallery/albums', [GalleryAlbumController::class, 'index'])->name('api.v1.gallery.albums.index');

    // Master data untuk form profil / pendaftaran
    Route::prefix('regions')->name('api.v1.regions.')->controller(RegionController::class)->group(function () {
        Route::get('/regencies', 'regencies')->name('regencies');
        Route::get('/regencies/{regency}/districts', 'districts')->where('regency', '\d{2}\.\d{2}')->name('districts');
        Route::get('/districts/{district}/villages', 'villages')->where('district', '\d{2}\.\d{2}\.\d{2}')->name('villages');
    });
    Route::get('/vehicle-brands', VehicleBrandController::class)->name('api.v1.vehicle-brands');

    Route::prefix('guides/infographics')->name('api.v1.guides.infographics.')->controller(GuideInfographicController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/categories', 'categories')->name('categories');
    });

    // Web Playbook: list + isi PDF untuk dibaca (unduh hanya member, lihat grup v1/member)
    Route::prefix('guides/playbooks')->name('api.v1.guides.playbooks.')->controller(GuidePlaybookController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{playbook}/file', 'file')->whereNumber('playbook')->name('file');
    });

    // Dokumen regulasi: list + isi PDF (dibuka di tab baru, siapa saja)
    Route::prefix('guides/regulations')->name('api.v1.guides.regulations.')->controller(GuideRegulationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{regulation}/file', 'file')->whereNumber('regulation')->name('file');
    });
});

/*
| Pendaftaran member baru (form /daftar). Store & resend dipanggil server Next.js (FRONTEND_API_TOKEN) yang meneruskan
| IP pengunjung lewat X-Forwarded-For → throttle per pengunjung. Link verifikasi dibuka langsung dari e-mail (signed URL).
| Halaman bayar iuran pendaftaran (/daftar/bayar) memakai token dari link e-mail (RegistrationPaymentController).
*/
Route::prefix('v1/registrations')->name('api.v1.registrations.')->controller(MemberRegistrationController::class)->group(function () {
    Route::post('/', 'store')->middleware(['frontend.token', 'throttle:member-registration'])->name('store');
    Route::post('/resend-verification', 'resendVerification')
        ->middleware(['frontend.token', 'throttle:member-registration-resend'])->name('resend');
    Route::get('/verify/{member}/{hash}', 'verify')
        ->where(['member' => '\d+', 'hash' => '[a-f0-9]{40}'])
        ->middleware('throttle:30,1')->name('verify');
});

Route::prefix('v1/registrations/payment')->name('api.v1.registrations.payment.')
    ->middleware('frontend.token')
    ->controller(RegistrationPaymentController::class)->group(function () {
        Route::post('/', 'show')->middleware('throttle:registration-payment-status')->name('show');
        Route::post('/checkout', 'checkout')->middleware('throttle:registration-payment-create')->name('checkout');
        Route::post('/status', 'status')->middleware('throttle:registration-payment-status')->name('status');
    });

/*
| Auth member (login dari FE). Login dipanggil server Next.js → wajib FRONTEND_API_TOKEN; Next.js meneruskan IP
| pengunjung lewat X-Forwarded-For supaya throttle & rate limit login per pengunjung, bukan per server FE.
| Setelah login, request memakai token member (Bearer) dan hanya token milik Member yang diterima.
*/
Route::prefix('v1/member')->name('api.v1.member.')->group(function () {
    Route::post('/login', [MemberAuthController::class, 'login'])
        ->middleware(['frontend.token', 'throttle:20,1'])
        ->name('login');

    // Lupa kata sandi (belum login): minta link → cek link → simpan kata sandi baru
    Route::prefix('password')->name('password.')->controller(MemberPasswordResetController::class)
        ->middleware(['frontend.token', 'throttle:member-password-reset'])->group(function () {
            Route::post('/forgot', 'forgot')->name('forgot');
            Route::post('/reset/check', 'check')->name('reset.check');
            Route::post('/reset', 'reset')->name('reset');
        });

    Route::middleware(['auth:sanctum', 'member', 'throttle:120,1'])->group(function () {
        Route::get('/me', [MemberAuthController::class, 'me'])->name('me');
        Route::post('/logout', [MemberAuthController::class, 'logout'])->name('logout');

        Route::get('/profile', [MemberProfileController::class, 'show'])->name('profile.show');
        Route::post('/profile', [MemberProfileController::class, 'update'])->name('profile.update'); // multipart (dokumen)
        Route::put('/password', [MemberPasswordController::class, 'update'])->middleware('throttle:member-password')->name('password.update');

        // Lonceng notifikasi di website
        Route::get('/notifications', [MemberNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read', [MemberNotificationController::class, 'markAsRead'])->name('notifications.read');

        // Simpanan (bookmark): diskusi forum, berita, artikel
        Route::prefix('bookmarks')->name('bookmarks.')->controller(MemberBookmarkController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/status', 'status')->name('status');
            Route::put('/', 'store')->middleware('throttle:member-bookmark')->name('store');
            Route::delete('/', 'destroy')->middleware('throttle:member-bookmark')->name('destroy');
        });

        // Forum (hanya member yang login)
        Route::prefix('forum')->name('forum.')->controller(MemberForumController::class)->group(function () {
            $slug = '[a-z0-9-]{1,190}';
            Route::get('/categories', 'categories')->name('categories');
            Route::get('/overview', 'overview')->name('overview');
            Route::get('/discussions', 'index')->name('discussions.index');
            Route::post('/discussions', 'store')->middleware('throttle:forum-discussion')->name('discussions.store');
            Route::get('/discussions/{slug}', 'show')->where('slug', $slug)->name('discussions.show');
            Route::get('/discussions/{slug}/comments', 'comments')->where('slug', $slug)->name('discussions.comments');
            Route::post('/discussions/{slug}/comments', 'comment')->where('slug', $slug)
                ->middleware('throttle:forum-comment')->name('discussions.comment');
            Route::put('/discussions/{slug}/rating', 'rate')->where('slug', $slug)
                ->middleware('throttle:forum-rating')->name('discussions.rate');
        });

        // Poin papan peringkat: server yang menentukan poin (config/points.php)
        Route::prefix('points')->name('points.')->controller(MemberPointController::class)->middleware('throttle:member-points')->group(function () {
            Route::post('/visit', 'visit')->name('visit');
            Route::post('/read/start', 'startReading')->name('read.start');
            Route::post('/read/claim', 'claimReading')->name('read.claim');
        });
        Route::get('/forum/leaderboard', [MemberPointController::class, 'leaderboard'])->name('forum.leaderboard');

        // Direktori anggota forum (data terbatas: No. lambung, nama, foto, merek, kota)
        Route::prefix('forum/members')->name('forum.members.')->controller(MemberDirectoryController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/cities', 'cities')->name('cities');
        });

        // Polling & voting forum (dibuat admin CMS; member hanya memilih)
        Route::prefix('forum/polls')->name('forum.polls.')->controller(MemberForumPollController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/{poll}/vote', 'vote')->whereNumber('poll')->middleware('throttle:forum-poll-vote')->name('vote');
        });

        Route::get('/playbooks/{playbook}/download', [MemberPlaybookController::class, 'download'])
            ->whereNumber('playbook')->name('playbooks.download');

        // Pendaftaran kegiatan (member + keluarga) & QRIS-nya
        Route::controller(EventRegistrationController::class)->name('event-registrations.')->group(function () {
            Route::get('/event-registrations', 'index')->name('index');
            Route::post('/events/{slug}/registrations', 'store')->where('slug', '[a-z0-9-]{1,190}')
                ->middleware('throttle:member-payment-create')->name('store');
            Route::post('/event-registrations/{code}/payment', 'pay')->where('code', '[A-Z0-9\-]{1,32}')
                ->middleware('throttle:member-payment-create')->name('pay');
        });

        // Bayar iuran (QRIS). Sengaja tanpa syarat "member aktif" — member nonaktif justru yang perlu bayar.
        Route::post('/payments/iuran', [IuranPaymentController::class, 'store'])
            ->middleware('throttle:member-payment-create')->name('payments.iuran');
        Route::get('/payments/{merchantRef}', [IuranPaymentController::class, 'show'])
            ->where('merchantRef', '[A-Za-z0-9\-]{1,64}')
            ->middleware('throttle:member-payment-status')->name('payments.show');
    });
});

/*
| Callback gateway pembayaran — publik (tanpa auth/CSRF). Tidak dipercaya begitu saja:
| diverifikasi awal di gateway (IP whitelist) + SUCCESS selalu dikonfirmasi ke API cek status.
*/
Route::post('/payments/yodu/callback', YoduCallbackController::class)
    ->middleware('throttle:payment-callback')
    ->name('api.payments.yodu.callback');

// Simulasi bayar untuk PAYMENT_DRIVER=fake — tidak terdaftar di production
if (! app()->isProduction()) {
    Route::post('/payments/fake/{merchantRef}/pay', FakePaymentController::class)
        ->where('merchantRef', '[A-Za-z0-9\-]{1,64}')
        ->name('api.payments.fake.pay');
}
