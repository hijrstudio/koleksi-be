<?php

use App\Models\Member;
use App\Models\MemberRenewalReminder;
use App\Models\User;
use App\Notifications\MembershipReactivationInvite;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function lapsedMember(int $number, array $attrs = []): Member
{
    $member = Member::factory()->create(['no_lambung' => $number]);
    $member->forceFill($attrs + [
        'status' => Member::STATUS_INACTIVE,
        'status_mode' => Member::MODE_AUTO,
        'paid_until' => '2024-08-31',
        'active_until' => '2024-09-30',
    ])->save();

    return $member->fresh();
}

beforeEach(function () {
    Notification::fake();
    config(['membership.renewal_url' => 'https://koleksi.club/daftar-ulang', 'membership.forgot_password_url' => 'https://koleksi.club/lupa-password']);
});

test('inactive members get the blast; members told recently, active, manual or pending are skipped; no repeat within the cooldown', function () {
    $lapsed = lapsedMember(1);
    $alreadyTold = lapsedMember(2);
    MemberRenewalReminder::create(['member_id' => $alreadyTold->id, 'period_end' => '2024-08-31', 'stage' => 'expired', 'channels' => ['mail'], 'sent_at' => now()]);
    $active = lapsedMember(3, ['status' => Member::STATUS_ACTIVE, 'paid_until' => now()->addMonths(6), 'active_until' => now()->addMonths(7)]);
    $manual = lapsedMember(4, ['status_mode' => Member::MODE_MANUAL]);
    $pending = lapsedMember(5);
    $pending->forceFill(['registration_status' => Member::REG_AWAITING_PAYMENT])->save();

    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])
        ->expectsOutputToContain('1 anggota dikirimi ajakan daftar ulang (1 lewat e-mail)')
        ->assertSuccessful();

    Notification::assertSentTo($lapsed, MembershipReactivationInvite::class);
    Notification::assertNotSentTo([$alreadyTold, $active, $manual, $pending], MembershipReactivationInvite::class);
    expect(MemberRenewalReminder::where('member_id', $lapsed->id)->where('stage', 'like', 'blast:%')->exists())->toBeTrue();

    // Dijalankan lagi: tidak terkirim dobel
    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->expectsOutputToContain('0 anggota dikirimi')->assertSuccessful();
    Notification::assertSentToTimes($lapsed, MembershipReactivationInvite::class, 1);
});

test('dry run and limit', function () {
    lapsedMember(1);
    lapsedMember(2);
    lapsedMember(3);

    $this->artisan('members:send-reactivation-invites', ['--dry-run' => true])
        ->expectsOutputToContain('[SIMULASI] 3 anggota akan dikirimi')
        ->assertSuccessful();
    Notification::assertNothingSent();
    expect(MemberRenewalReminder::count())->toBe(0);

    $this->artisan('members:send-reactivation-invites', ['--limit' => 2, '--gap' => 0])->assertSuccessful();
    expect(MemberRenewalReminder::where('stage', 'like', 'blast:%')->count())->toBe(2);
});

test('the blast can be sent again after the cooldown, never twice inside it', function () {
    config(['membership.blast_cooldown_days' => 3]);
    $member = lapsedMember(1);
    $toldLongAgo = lapsedMember(2);
    MemberRenewalReminder::create(['member_id' => $toldLongAgo->id, 'period_end' => '2024-08-31', 'stage' => 'expired', 'channels' => ['mail'], 'sent_at' => now()->subDays(10)]);

    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->expectsOutputToContain('2 anggota dikirimi')->assertSuccessful();

    // Masih dalam jeda 3 hari: tidak dikirim
    $this->travel(2)->days();
    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->expectsOutputToContain('0 anggota dikirimi')->assertSuccessful();

    // Lewat jeda: dikirim lagi
    $this->travel(2)->days();
    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->expectsOutputToContain('2 anggota dikirimi')->assertSuccessful();

    Notification::assertSentToTimes($member, MembershipReactivationInvite::class, 2);
    Notification::assertSentToTimes($toldLongAgo, MembershipReactivationInvite::class, 2);
    expect(MemberRenewalReminder::where('member_id', $member->id)->where('stage', 'like', 'blast:%')->count())->toBe(2);
});

test('the invite e-mail links to renewal and to setting a password', function () {
    $member = lapsedMember(7, ['nama_panggilan' => 'Budi']);
    $html = (string) (new MembershipReactivationInvite)->toMail($member)->render();

    expect($html)
        ->toContain('Halo Budi')
        ->toContain('#007')
        ->toContain('31 August 2024')
        ->toContain('https://koleksi.club/daftar-ulang')
        ->toContain('https://koleksi.club/lupa-password');
});

test('admins preview and send the blast from the CMS, and a second click inside the cooldown sends nothing', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $lapsed = lapsedMember(1, ['nama_lengkap' => 'Budi Lama']);
    lapsedMember(2, ['status' => Member::STATUS_ACTIVE, 'nama_lengkap' => 'Sari Aktif', 'paid_until' => now()->addMonths(6), 'active_until' => now()->addMonths(7)]);

    $this->actingAs($admin)->get(route('members.reactivation'))->assertOk()
        ->assertSee('Budi Lama')->assertDontSee('Sari Aktif')->assertSee('Kirim ke 1 anggota');

    $this->actingAs($admin)->post(route('members.reactivation.send'))->assertRedirect()
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'dikirim ke 1 anggota'));
    Notification::assertSentToTimes($lapsed, MembershipReactivationInvite::class, 1);
    Notification::assertSentToTimes($lapsed, MembershipReactivationInvite::class, 1);

    // Klik lagi: tidak dobel
    $this->actingAs($admin)->post(route('members.reactivation.send'))->assertSessionHas('success', fn (string $m) => str_contains($m, 'Tidak ada anggota yang perlu dikirimi'));
    Notification::assertSentToTimes($lapsed, MembershipReactivationInvite::class, 1);
    $this->actingAs($admin)->get(route('members.reactivation'))->assertSee('Tidak ada anggota yang perlu dikirimi saat ini');

    // Setelah jeda: muncul lagi dengan kolom terakhir dikirimi
    $this->travel(4)->days();
    $this->actingAs($admin)->get(route('members.reactivation'))->assertSee('Budi Lama')->assertSee('Kirim ke 1 anggota')->assertDontSee('belum pernah');
});

test('admins without the notify permission cannot open or send', function () {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create();
    lapsedMember(1);

    $this->actingAs($editor)->get(route('members.reactivation'))->assertForbidden();
    $this->actingAs($editor)->post(route('members.reactivation.send'))->assertForbidden();
    Notification::assertNothingSent();
});
