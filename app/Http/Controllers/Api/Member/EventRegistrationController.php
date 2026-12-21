<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EventRegistrationRequest;
use App\Http\Resources\EventRegistrationResource;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Services\EventRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pendaftaran & pembayaran kegiatan dari website. Status pembayaran dipolling lewat GET /member/payments/{ref}
 * yang sama dengan iuran.
 */
class EventRegistrationController extends Controller
{
    private const LIMIT = 50;

    public function __construct(private EventRegistrationService $registrations) {}

    /** GET /api/v1/member/event-registrations — pendaftaran milik member, tanpa yang diganti sendiri oleh member. */
    public function index(Request $request): JsonResponse
    {
        $rows = EventRegistration::query()
            ->where('member_id', $this->member($request)->id)
            ->where(fn ($q) => $q->where('status', '!=', EventRegistration::CANCELLED)
                ->orWhereNotNull('cancelled_by')->orWhereNotNull('paid_at'))
            ->with(['event', 'participants'])
            ->latest('id')->limit(self::LIMIT)->get();

        return response()->json(['data' => EventRegistrationResource::collection($rows)->resolve($request)]);
    }

    /** POST /api/v1/member/events/{slug}/registrations — daftar; payment null = gratis, langsung terkonfirmasi. */
    public function store(EventRegistrationRequest $request): JsonResponse
    {
        $result = $this->registrations->register($request->event(), $this->member($request), $request->validated());

        return response()->json(['data' => [
            'code' => $result['registration']->code,
            'status' => $result['registration']->status,
            'payment' => $result['payment']?->toCheckoutArray(),
        ]], 201);
    }

    /** POST /api/v1/member/event-registrations/{code}/payment — lanjutkan pembayaran / QRIS baru. */
    public function pay(Request $request, string $code): JsonResponse
    {
        $registration = EventRegistration::query()
            ->where('member_id', $this->member($request)->id)->where('code', $code)->firstOrFail();

        return response()->json(['data' => $this->registrations->pay($registration)->toCheckoutArray()], 201);
    }

    private function member(Request $request): Member
    {
        /** @var Member */
        return $request->user();
    }
}
