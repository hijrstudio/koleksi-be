<?php

namespace App\Http\Resources;

use App\Models\EventParticipant;
use App\Models\EventRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pendaftaran kegiatan milik member (halaman "Kegiatan Saya").
 *
 * @mixin EventRegistration
 */
class EventRegistrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'status' => $this->status,
            'phone' => $this->phone,
            'persons' => $this->persons,
            'total' => $this->total,
            'can_pay' => $this->isPending() && $this->event->isRegistrationOpen(),
            'needs_refund' => $this->needsRefund(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'participants' => $this->participants->map(fn (EventParticipant $p) => [
                'name' => $p->name,
                'category' => $p->category,
                'age' => $p->age,
                'price' => $p->price,
                'shirt_size' => $p->shirt_size,
            ])->values(),
            'event' => (new EventCardResource($this->event))->resolve($request),
        ];
    }
}
