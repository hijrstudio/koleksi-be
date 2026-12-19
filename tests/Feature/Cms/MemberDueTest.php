<?php

use App\Models\Member;
use App\Models\MemberDue;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MembershipDuesRecorded;
use App\Services\MembershipService;
use App\Services\TransactionReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-19 10:00:00');
    Notification::fake();
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Bendahara']);
    $this->admin->assignRole('super-admin');

    // Bergabung 10 Feb 2025, lunas periode 2025-2026 (10 Feb 2025 – 9 Feb 2026) → periode berikutnya 2026-2027
    $this->member = Member::factory()->active()->create(['no_lambung' => 7, 'tgl_bergabung' => '2025-02-10']);
    $this->member->dues()->create([
        'invoice_number' => 'IUR-2526-0007', 'period_label' => '2025-2026',
        'period_start' => '2025-02-10', 'period_end' => '2026-02-09', 'amount' => 300000,
        'status' => MemberDue::PAID, 'payment_method' => 'online', 'paid_at' => '2025-02-10 05:00:00',
    ]);
    app(MembershipService::class)->refreshStatus($this->member);
    $this->member->refresh();
});

function recordDue(array $overrides = [])
{
    return test()->actingAs(test()->admin)->post(route('members.dues.store', test()->member), $overrides + [
        'period_start' => '2026-02-10',
        'payment_method' => 'transfer',
        'paid_at' => '2026-12-18',
        'notes' => 'Transfer BCA',
    ]);
}

test('the member page offers the next period and the record form', function () {
    $this->actingAs($this->admin)->get(route('members.show', $this->member))
        ->assertOk()
        ->assertSee('Catat Pembayaran')
        ->assertViewHas('defaultDuePeriod', '2026-02-10')
        ->assertViewHas('dueOptions', fn ($o) => $o->pluck('label')->all() === ['2026-2027']);
});

test('recording an offline payment settles the period, extends membership, notifies and reports it', function () {
    recordDue()->assertRedirect()->assertSessionHas('success');

    $due = $this->member->dues()->whereDate('period_start', '2026-02-10')->sole();
    expect($due->status)->toBe(MemberDue::PAID)
        ->and($due->payment_method)->toBe('transfer')
        ->and($due->recorded_by)->toBe($this->admin->id)
        ->and($due->amount)->toBe(300000)
        ->and($due->paid_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'))->toBe('2026-12-18 12:00')
        ->and($due->notes)->toContain('Transfer BCA');

    $this->member->refresh();
    expect($this->member->paid_until->toDateString())->toBe('2027-02-09')
        ->and($this->member->status)->toBe(Member::STATUS_ACTIVE);

    Notification::assertSentTo($this->member, MembershipDuesRecorded::class);
    expect($this->member->statusLogs()->count())->toBeGreaterThan(0);

    expect(app(TransactionReport::class)->summary(['status' => 'success'])['by_source']['admin'])
        ->toBe(['count' => 1, 'gross' => 300000]);
    $this->actingAs($this->admin)->get(route('transactions.index', ['source' => 'admin']))
        ->assertOk()->assertSee($due->invoice_number);
});

test('an already-paid or unknown period, a future date and a bad method are rejected', function () {
    recordDue(['period_start' => '2025-02-10'])->assertSessionHasErrors('period_start');
    recordDue(['period_start' => '2030-02-10'])->assertSessionHasErrors('period_start');
    recordDue(['paid_at' => '2026-12-20'])->assertSessionHasErrors('paid_at');
    recordDue(['payment_method' => 'online'])->assertSessionHasErrors('payment_method');

    expect($this->member->dues()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('an open QRIS for the due needs an explicit confirmation', function () {
    $due = app(MembershipService::class)->invoiceFor($this->member, app(MembershipService::class)->termForYear($this->member, 2026));
    $payment = Payment::create([
        'member_id' => $this->member->id, 'gateway' => 'fake', 'merchant_ref' => 'KLK-OPEN-1',
        'amount' => 300000, 'status' => Payment::PENDING, 'expired_at' => now()->addMinutes(20),
    ]);
    $payment->items()->create(['member_due_id' => $due->id, 'amount' => 300000]);

    recordDue()->assertSessionHasErrors('confirm_open_qris');
    expect($due->fresh()->status)->toBe(MemberDue::UNPAID);

    recordDue(['confirm_open_qris' => '1'])->assertSessionHasNoErrors();
    expect($due->fresh()->status)->toBe(MemberDue::PAID);
});

test('a manual-status member gets a warning that the status was not changed', function () {
    $this->member->forceFill(['status_mode' => 'manual', 'status' => Member::STATUS_INACTIVE])->save();

    recordDue()->assertSessionHas('warning');
    expect($this->member->fresh()->status)->toBe(Member::STATUS_INACTIVE);
});

test('cancelling a recorded payment reverts it and recalculates the active period', function () {
    recordDue();
    $due = $this->member->dues()->whereDate('period_start', '2026-02-10')->sole();

    $this->actingAs($this->admin)->post(route('members.dues.cancel', [$this->member, $due]), ['reason' => 'x'])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->post(route('members.dues.cancel', [$this->member, $due]), ['reason' => 'Salah input member'])
        ->assertRedirect()->assertSessionHas('success');

    $due->refresh();
    expect($due->status)->toBe(MemberDue::UNPAID)
        ->and($due->payment_method)->toBeNull()
        ->and($due->recorded_by)->toBeNull()
        ->and($due->notes)->toContain('Salah input member')
        ->and($this->member->fresh()->paid_until->toDateString())->toBe('2026-02-09');

    // Setelah dibatalkan, periodenya bisa dicatat lagi
    recordDue()->assertSessionHasNoErrors();
    expect($due->fresh()->status)->toBe(MemberDue::PAID);
});

test('online, imported or other-member dues cannot be cancelled', function () {
    $online = $this->member->dues()->sole();
    $this->actingAs($this->admin)->post(route('members.dues.cancel', [$this->member, $online]), ['reason' => 'Coba batalkan'])
        ->assertSessionHasErrors();
    expect($online->fresh()->status)->toBe(MemberDue::PAID);

    $other = Member::factory()->active()->create();
    $this->actingAs($this->admin)->post(route('members.dues.cancel', [$other, $online]), ['reason' => 'Coba batalkan'])
        ->assertNotFound();
});

test('admins without members.update cannot record or cancel', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('members.view');

    $this->actingAs($viewer)->post(route('members.dues.store', $this->member), [
        'period_start' => '2026-02-10', 'payment_method' => 'cash', 'paid_at' => '2026-12-18',
    ])->assertForbidden();

    $due = $this->member->dues()->sole();
    $this->actingAs($viewer)->post(route('members.dues.cancel', [$this->member, $due]), ['reason' => 'Coba batalkan'])
        ->assertForbidden();
    expect($this->member->dues()->count())->toBe(1);
});
