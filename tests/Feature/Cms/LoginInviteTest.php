<?php

use App\Jobs\SendMemberLoginInvite;
use App\Models\Member;
use App\Models\User;
use App\Notifications\MemberLoginInvite;
use App\Services\LoginInvites;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/** Anggota hasil impor: resmi, tanpa registered_at, kata sandi awal "Koleksi" + 4 digit HP. */
function importedMember(int $number, array $attrs = []): Member
{
    $member = Member::factory()->create(['no_lambung' => $number, 'password' => 'Koleksi1234']);
    $member->forceFill($attrs + [
        'registration_status' => Member::REG_APPROVED,
        'registered_at' => null,
        'must_change_password' => true,
    ])->save();

    return $member->fresh();
}

/** Kata sandi yang tertulis di e-mail (kotak Username / Password). */
function invitePassword(MemberLoginInvite $notification, Member $member): string
{
    $html = collect($notification->toMail($member)->introLines)->map(fn ($l) => (string) $l)->implode("\n");
    preg_match('/Password<\/td><td[^>]*>([^<]+)</', $html, $m);

    return html_entity_decode($m[1] ?? '');
}

beforeEach(function () {
    Notification::fake();
    config(['membership.login_invite_url' => 'https://koleksi.club/masuk', 'membership.blast_cooldown_days' => 3]);
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('only imported members who have not changed their password get a new random password by e-mail', function () {
    $neverLoggedIn = importedMember(906, ['nama_panggilan' => 'Oka']);
    $usesOldPassword = importedMember(907, ['last_login_at' => now()->subDay()]);
    $changed = importedMember(908, ['must_change_password' => false]);
    $selfRegistered = importedMember(909, ['registered_at' => now()->subMonth()]);
    $noEmail = importedMember(910, ['email' => null]);
    $pending = importedMember(911, ['registration_status' => Member::REG_AWAITING_PAYMENT]);

    $this->actingAs($this->admin)->get(route('members.login-invites'))->assertOk()
        ->assertSee('#906')->assertSee('#907')->assertDontSee('#908')->assertDontSee('#909');

    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 50])
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'untuk 2 anggota'));

    foreach ([$neverLoggedIn, $usesOldPassword] as $member) {
        Notification::assertSentTo($member, MemberLoginInvite::class, function (MemberLoginInvite $n, array $channels) use ($member) {
            $password = invitePassword($n, $member);
            $fresh = $member->fresh();

            return $channels === ['mail']
                && preg_match('/^[A-Za-z2-9]{4}-[A-Za-z2-9]{4}$/', $password)
                && Hash::check($password, $fresh->password)
                && ! Hash::check('Koleksi1234', $fresh->password)
                && $fresh->must_change_password
                && $fresh->login_invite_sent_at !== null;
        });
    }

    $mail = Notification::sent($neverLoggedIn, MemberLoginInvite::class)->first()->toMail($neverLoggedIn);
    expect($mail->subject)->toBe('Data login MyProfile KOLEKSI Anda')
        ->and($mail->greeting)->toBe('Halo Oka,')
        ->and($mail->actionText)->toBe('Masuk ke MyProfile')
        ->and($mail->actionUrl)->toBe('https://koleksi.club/masuk')
        ->and(implode(' ', array_map('strval', $mail->introLines)))->toContain('No. anggota #906')->toContain($neverLoggedIn->email);

    Notification::assertNotSentTo([$changed, $selfRegistered, $noEmail, $pending], MemberLoginInvite::class);
    foreach ([$changed, $selfRegistered, $pending] as $member) {
        expect(Hash::check('Koleksi1234', $member->fresh()->password))->toBeTrue();
    }
});

test('a member is not sent again within the cooldown, but can be after it', function () {
    $member = importedMember(1);

    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 10]);
    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 10])
        ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Tidak ada anggota'));
    Notification::assertSentToTimes($member, MemberLoginInvite::class, 1);

    $this->travel(4)->days();
    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 10]);
    Notification::assertSentToTimes($member, MemberLoginInvite::class, 2);
});

test('the batch is limited per click and the limit is validated', function () {
    Queue::fake();
    foreach (range(1, 5) as $n) {
        importedMember($n);
    }

    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 3])->assertSessionHasNoErrors();
    Queue::assertPushed(SendMemberLoginInvite::class, 3);
    expect(Member::query()->whereNotNull('login_invite_sent_at')->count())->toBe(3);

    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => LoginInvites::MAX_BATCH + 1])->assertSessionHasErrors('limit');
    $this->actingAs($this->admin)->post(route('members.login-invites.send'), ['limit' => 0])->assertSessionHasErrors('limit');
});

test('the job skips a member who changed the password after the blast, and a failed send keeps the old password', function () {
    $member = importedMember(1);
    $member->forceFill(['must_change_password' => false])->save();

    (new SendMemberLoginInvite($member->id))->handle();
    Notification::assertNothingSent();
    expect(Hash::check('Koleksi1234', $member->fresh()->password))->toBeTrue();

    // Pengiriman e-mail gagal → transaksi dibatalkan, password lama tetap berlaku; job gagal membuka lagi masa jeda
    $other = importedMember(2, ['login_invite_sent_at' => now()]);
    Notification::shouldReceive('sendNow')->andThrow(new RuntimeException('SMTP down'));
    expect(fn () => (new SendMemberLoginInvite($other->id))->handle())->toThrow(RuntimeException::class);
    expect(Hash::check('Koleksi1234', $other->fresh()->password))->toBeTrue();

    (new SendMemberLoginInvite($other->id))->failed(new RuntimeException('SMTP down'));
    expect($other->fresh()->login_invite_sent_at)->toBeNull();
    expect(DB::table('jobs')->count())->toBe(0);
});

test('only admins with members.notify can open or send the login blast', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('members.login-invites'))->assertForbidden();
    $this->actingAs($member)->post(route('members.login-invites.send'), ['limit' => 1])->assertForbidden();
});

test('generated passwords always mix upper case, lower case and digits', function () {
    foreach (range(1, 200) as $_) {
        $p = LoginInvites::makePassword();
        expect($p)->toMatch('/^[A-Za-z2-9]{4}-[A-Za-z2-9]{4}$/')->toMatch('/[A-Z]/')->toMatch('/[a-z]/')->toMatch('/\d/');
    }
});
