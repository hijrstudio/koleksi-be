<?php

use App\Enums\EventPhase;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\EventRegistrationCancelled;
use App\Notifications\EventRegistrationConfirmed;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\PaymentService;
use App\Services\TransactionReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Notification::fake();
    config(['services.frontend.api_token' => 'test-token', 'yodu.driver' => 'fake', 'membership.annual_fee' => 150000]);
    $this->travelTo('2026-12-01 03:00:00');   // 10.00 WIB
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->member = Member::factory()->create();
    $this->event = touringEvent();
    Sanctum::actingAs($this->member, ['member']);
});

function touringEvent(array $attrs = []): Event
{
    return Event::factory()->published()->between('2026-12-20', '2026-12-22')
        ->for(EventCategory::factory()->published(), 'category')
        ->create($attrs + ['registration_open' => true, 'price_adult' => 500000, 'price_child' => 250000]);
}

function family(): array
{
    return [
        ['name' => 'Budi  Santoso'],
        ['name' => 'Kakak', 'age' => 12],   // tepat 12 = dewasa
        ['name' => 'Adik', 'age' => 11],
        ['name' => 'Balita', 'age' => 4],
    ];
}

function registerEvent(?array $participants = null, ?Event $event = null)
{
    $event ??= test()->event;

    return test()->postJson("/api/v1/member/events/{$event->slug}/registrations", [
        'phone' => '0812-3456 7890', 'participants' => $participants ?? family(),
    ]);
}

function payEvent(string $ref): void
{
    test()->postJson("/api/payments/fake/{$ref}/pay?status=success")->assertOk();
    app(PaymentService::class)->apply(app(PaymentGateway::class)->checkStatus(Payment::where('merchant_ref', $ref)->sole()));
}

function eventDetail(Event $event)
{
    return test()->withToken('test-token')->getJson("/api/v1/events/{$event->slug}");
}

test('the total is counted by the server per person and paid with one QRIS that has its own reference', function () {
    $data = registerEvent()->assertCreated()->json('data');

    expect($data['status'])->toBe('pending')
        ->and($data['payment']['amount'])->toBe(1250000)
        ->and($data['payment']['merchant_ref'])->toStartWith(sprintf('KLKE%05d-', $this->event->id));

    $registration = EventRegistration::with('participants')->sole();
    expect($registration->phone)->toBe('081234567890')
        ->and($registration->participants->pluck('category')->all())->toBe(['adult', 'adult', 'child', 'toddler'])
        ->and($registration->participants->pluck('price')->all())->toBe([500000, 500000, 250000, 0])
        ->and($registration->participants[0]->name)->toBe('Budi Santoso')
        ->and(Payment::sole()->purpose)->toBe(Payment::PURPOSE_EVENT);

    payEvent($data['payment']['merchant_ref']);

    $this->getJson('/api/v1/member/payments/'.$data['payment']['merchant_ref'])->assertOk()->assertJsonPath('data.status', 'success');
    expect($registration->fresh())->status->toBe('confirmed')->payment_method->toBe('online')->paid_at->not->toBeNull();
    expect($this->member->dues()->where('status', 'paid')->count())->toBe(0);   // iuran tidak tersentuh
    Notification::assertSentToTimes($this->member, EventRegistrationConfirmed::class, 1);

    $this->getJson('/api/v1/member/event-registrations')->assertOk()
        ->assertJsonPath('data.0.status', 'confirmed')->assertJsonPath('data.0.event.slug', $this->event->slug);
});

test('guests cannot register and prices sent by the client are ignored', function () {
    registerEvent([['name' => 'A', 'price' => 1, 'category' => 'toddler']])->assertCreated()
        ->assertJsonPath('data.payment.amount', 500000);

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/member/events/{$this->event->slug}/registrations", ['phone' => '081234567890', 'participants' => family()])
        ->assertUnauthorized();
});

test('an event QR and a dues QR do not cancel each other', function () {
    $this->member->update(['tgl_bergabung' => '2024-08-01']);
    $event = registerEvent()->json('data.payment.merchant_ref');
    $dues = $this->postJson('/api/v1/member/payments/iuran')->assertCreated()->json('data.merchant_ref');

    expect(Payment::where('merchant_ref', $event)->value('status'))->toBe('pending')
        ->and(Payment::where('merchant_ref', $dues)->value('status'))->toBe('pending')
        ->and($dues)->not->toStartWith('KLKE');
});

test('registration closes the day before the event in WIB and respects the admin deadline', function () {
    $this->travelTo('2026-12-19 16:59:00');   // 23.59 WIB
    registerEvent()->assertCreated();
    $this->travelTo('2026-12-19 17:00:00');   // 00.00 WIB hari H
    registerEvent()->assertUnprocessable()->assertJsonValidationErrors('event');

    $this->travelTo('2026-12-01 03:00:00');
    registerEvent(null, touringEvent(['registration_closes_at' => '2026-11-30']))->assertUnprocessable();
    registerEvent(null, touringEvent(['registration_open' => false]))->assertUnprocessable();
});

test('the quota counts children, holds seats while the QR is valid and releases them afterwards', function () {
    $this->event->update(['quota' => 5]);
    registerEvent()->assertCreated();   // 4 orang ditahan

    $other = Member::factory()->create();
    Sanctum::actingAs($other, ['member']);
    registerEvent([['name' => 'A'], ['name' => 'B']])->assertUnprocessable()->assertJsonValidationErrors('quota');
    eventDetail($this->event)->assertJsonPath('data.registration.seats_left', 1);

    $this->travel(20)->minutes();
    registerEvent([['name' => 'A'], ['name' => 'B']])->assertCreated();
});

test('registering again replaces the unpaid registration, but adds to a paid one', function () {
    $first = registerEvent()->json('data');
    $second = registerEvent([['name' => 'A']])->assertCreated()->json('data');

    expect(EventRegistration::where('code', $first['code'])->value('status'))->toBe('cancelled')
        ->and(Payment::where('merchant_ref', $first['payment']['merchant_ref'])->value('status'))->toBe('cancelled');
    $this->getJson('/api/v1/member/event-registrations')->assertJsonCount(1, 'data');   // yang diganti tidak tampil

    payEvent($second['payment']['merchant_ref']);
    registerEvent([['name' => 'B']])->assertCreated();
    expect(EventRegistration::where('code', $second['code'])->value('status'))->toBe('confirmed');
});

test('an expired QR can be replaced from my events, only by the owner', function () {
    $data = registerEvent()->json('data');
    $url = "/api/v1/member/event-registrations/{$data['code']}/payment";

    $this->postJson($url)->assertCreated()->assertJsonPath('data.merchant_ref', $data['payment']['merchant_ref']);   // masih berlaku
    $this->travel(20)->minutes();
    $new = $this->postJson($url)->assertCreated()->json('data.merchant_ref');
    expect($new)->not->toBe($data['payment']['merchant_ref']);

    Sanctum::actingAs(Member::factory()->create(), ['member']);
    $this->postJson($url)->assertNotFound();
});

test('a free registration is confirmed without a payment', function () {
    registerEvent([['name' => 'Balita', 'age' => 2]])->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.payment', null);
    expect(Payment::count())->toBe(0);
});

test('validation: names, phone, shirt size and the QRIS limit', function () {
    registerEvent([['name' => '']])->assertJsonValidationErrors('participants.0.name');
    $this->postJson("/api/v1/member/events/{$this->event->slug}/registrations", ['phone' => 'abc', 'participants' => family()])
        ->assertJsonValidationErrors('phone');

    $this->event->update(['shirt_size_enabled' => true]);
    registerEvent([['name' => 'A']])->assertJsonValidationErrors('participants.0.shirt_size');
    registerEvent([['name' => 'A', 'shirt_size' => 'XL']])->assertCreated();

    $this->event->update(['price_adult' => 6000000]);
    registerEvent([['name' => 'A', 'shirt_size' => 'L'], ['name' => 'B', 'shirt_size' => 'L']])->assertJsonValidationErrors('participants');
});

test('the event detail exposes the registration settings only when opened', function () {
    eventDetail($this->event)->assertOk()
        ->assertJsonPath('data.registration.state', 'open')
        ->assertJsonPath('data.registration.closes_at', '2026-12-19')
        ->assertJsonPath('data.registration.price_child', 250000)
        ->assertJsonPath('data.registration.shirt_sizes', []);

    $closed = touringEvent(['registration_open' => false]);
    eventDetail($closed)->assertJsonPath('data.registration', null);
});

test('a flat price ignores age, for workshops', function () {
    $this->event->update(['price_by_age' => false, 'price_adult' => 150000]);
    eventDetail($this->event)->assertJsonPath('data.registration.price_by_age', false);

    $data = registerEvent()->assertCreated()->json('data');
    expect($data['payment']['amount'])->toBe(600000);   // 4 orang, termasuk anak & balita
    $participants = EventRegistration::sole()->participants;
    expect($participants->pluck('category')->unique()->all())->toBe(['general'])
        ->and($participants->pluck('age')->filter()->all())->toBe([]);

    payEvent($data['payment']['merchant_ref']);
    $this->actingAs($this->admin)->get(route('events.registrations.index', $this->event))->assertOk()
        ->assertSee('Umum 4')->assertDontSee('Dewasa');
});

test('the event phase changes at midnight WIB', function () {
    $this->travelTo('2026-12-19 16:59:00');
    expect($this->event->fresh()->phase)->toBe(EventPhase::Upcoming);
    $this->travelTo('2026-12-19 17:00:00');
    expect($this->event->fresh()->phase)->toBe(EventPhase::Ongoing)
        ->and(Event::query()->phase(EventPhase::Ongoing)->count())->toBe(1);
    $this->travelTo('2026-12-22 17:00:00');
    expect($this->event->fresh()->phase)->toBe(EventPhase::Done);
});

// ---------- CMS ----------

test('an admin records an offline payment and it shows in the transaction report', function () {
    $data = registerEvent()->json('data');
    $registration = EventRegistration::sole();

    $this->actingAs($this->admin)->post(route('events.registrations.pay', [$this->event, $registration]), [
        'payment_method' => 'transfer', 'paid_at' => '2026-11-30', 'notes' => 'BCA',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($registration->fresh())->status->toBe('confirmed')->recorded_by->toBe($this->admin->id)
        ->and($registration->fresh()->paid_at->toDateTimeString())->toBe('2026-11-30 05:00:00')   // 12.00 WIB
        ->and(Payment::where('merchant_ref', $data['payment']['merchant_ref'])->value('status'))->toBe('cancelled');

    expect(app(TransactionReport::class)->summary([])['by_source']['admin'])->toBe(['count' => 1, 'gross' => 1250000]);
    $this->actingAs($this->admin)->get(route('transactions.index', ['source' => 'admin']))->assertOk()
        ->assertSee($registration->code)->assertSee('(4 orang)');
});

test('cancelling a paid registration asks for a refund, and marking it refunded removes the income', function () {
    $ref = registerEvent()->json('data.payment.merchant_ref');
    payEvent($ref);
    $registration = EventRegistration::sole();
    $report = fn () => app(TransactionReport::class)->summary([])['by_source']['event'];
    expect($report())->toBe(['count' => 1, 'gross' => 1250000]);
    $this->actingAs($this->admin)->get(route('transactions.index', ['source' => 'event']))->assertOk()->assertSee($ref)->assertSee('QRIS Kegiatan');

    $this->post(route('events.registrations.cancel', [$this->event, $registration]), ['reason' => 'Batal ikut'])->assertSessionHasNoErrors();
    expect($registration->fresh()->needsRefund())->toBeTrue()->and($report()['count'])->toBe(1);
    Notification::assertSentTo($this->member, EventRegistrationCancelled::class);
    $this->get(route('events.registrations.index', [$this->event, 'status' => 'refund']))->assertOk()->assertSee($registration->code)->assertSee('Perlu refund');

    $this->post(route('events.registrations.refund', [$this->event, $registration]))->assertSessionHasNoErrors();
    expect($registration->fresh()->needsRefund())->toBeFalse()->and($report()['count'])->toBe(0);

    payEvent($ref);   // callback ulang tidak menghidupkan pembayaran yang sudah direfund
    expect(Payment::sole()->status)->toBe(Payment::REFUNDED);
});

test('a QR paid after the registration was cancelled is flagged for a refund', function () {
    $ref = registerEvent()->json('data.payment.merchant_ref');
    $registration = EventRegistration::sole();
    $this->actingAs($this->admin)->post(route('events.registrations.cancel', [$this->event, $registration]), ['reason' => 'Batal ikut']);

    payEvent($ref);
    expect($registration->fresh())->status->toBe('cancelled')->needsRefund()->toBeTrue()
        ->and(Payment::sole()->failure_reason)->toContain('Perlu refund');
});

test('the participant page recaps confirmed people and exports one row per participant', function () {
    $this->event->update(['shirt_size_enabled' => true]);
    payEvent(registerEvent([['name' => '=Budi', 'shirt_size' => 'XL'], ['name' => 'Adik', 'age' => 7, 'shirt_size' => 'S']])->json('data.payment.merchant_ref'));

    $this->actingAs($this->admin)->get(route('events.registrations.index', $this->event))->assertOk()
        ->assertSee('Dewasa 1 · Anak 1 · Balita 0')->assertSee('S 1 · XL 1')->assertSee('Rp 750.000');
    $this->get(route('events.index'))->assertOk()->assertSee('Peserta (2)');

    $csv = $this->get(route('events.registrations.export', $this->event))->assertOk()->streamedContent();
    expect(substr_count(trim($csv), "\n"))->toBe(2)->and($csv)->toContain("'=Budi")->toContain('Adik');
});

test('an event with registrations cannot be deleted, and settings survive closing', function () {
    registerEvent();
    $this->actingAs($this->admin)->delete(route('events.destroy', $this->event))->assertSessionHas('error');
    $this->assertModelExists($this->event);

    $payload = [
        'event_category_id' => $this->event->event_category_id, 'title' => ['id' => 'Touring'], 'description' => ['id' => '<p>x</p>'],
        'start_date' => '2026-12-20', 'location' => 'Bali', 'status' => 'published',
    ];
    $this->get(route('events.edit', $this->event))->assertOk()->assertSee('Satu harga per orang');
    $this->put(route('events.update', $this->event), $payload + ['registration_open' => '1', 'price_adult' => '', 'child_max_age' => '12', 'toddler_max_age' => '5'])
        ->assertSessionHasErrors('price_adult');
    $this->put(route('events.update', $this->event), $payload + ['registration_open' => '1', 'price_adult' => '700000', 'price_child' => '', 'quota' => '40', 'child_max_age' => '12', 'toddler_max_age' => '5', 'shirt_size_enabled' => '1', 'price_by_age' => '0'])
        ->assertSessionHasNoErrors();
    expect($this->event->fresh())->price_adult->toBe(700000)->price_child->toBeNull()->quota->toBe(40)->price_by_age->toBeFalse()->shirt_size_enabled->toBeTrue();

    $this->put(route('events.update', $this->event), $payload + ['registration_open' => '0'])->assertSessionHasNoErrors();
    expect($this->event->fresh())->registration_open->toBeFalse()->price_adult->toBe(700000);
});
