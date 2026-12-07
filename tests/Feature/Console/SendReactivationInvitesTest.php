<?php

use App\Models\Member;
use App\Models\MemberRenewalReminder;
use App\Notifications\MembershipReactivationInvite;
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

test('inactive members never told about their lapsed period get one invite, and only once', function () {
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
    expect(MemberRenewalReminder::where('member_id', $lapsed->id)->where('stage', 'reactivation')->exists())->toBeTrue();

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
    expect(MemberRenewalReminder::where('stage', 'reactivation')->count())->toBe(2);
});

test('a member who renews later and lapses again is invited again for the new period', function () {
    $member = lapsedMember(1);
    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->assertSuccessful();

    $member->forceFill(['paid_until' => '2025-08-31', 'active_until' => '2025-09-30'])->save();
    $this->artisan('members:send-reactivation-invites', ['--gap' => 0])->assertSuccessful();

    Notification::assertSentToTimes($member, MembershipReactivationInvite::class, 2);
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
