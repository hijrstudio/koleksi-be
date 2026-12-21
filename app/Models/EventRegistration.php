<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pendaftaran kegiatan oleh satu member untuk 1..n peserta (dirinya & keluarga).
 * Status hanya diubah lewat App\Services\EventRegistrationService / EventRegistrationConfirmer.
 */
class EventRegistration extends Model
{
    public const PENDING = 'pending';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    /** Pembayaran di luar website yang dicatat admin. */
    public const OFFLINE_METHODS = ['transfer' => 'Transfer', 'cash' => 'Tunai'];

    protected $fillable = [
        'event_id', 'member_id', 'code', 'status', 'phone', 'persons', 'total', 'held_until',
        'payment_method', 'paid_at', 'confirmed_at', 'recorded_by',
        'cancelled_at', 'cancelled_by', 'cancel_reason', 'refunded_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'persons' => 'integer',
            'total' => 'integer',
            'held_until' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function participants(): HasMany
    {
        return $this->hasMany(EventParticipant::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Memakai kuota: sudah lunas, atau QR-nya masih berlaku. */
    public function scopeHoldingSeats(Builder $q): void
    {
        $q->where(fn (Builder $w) => $w
            ->where('status', self::CONFIRMED)
            ->orWhere(fn (Builder $p) => $p->where('status', self::PENDING)->where('held_until', '>', now())));
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Dibatalkan padahal uangnya sudah masuk dan belum dikembalikan. */
    public function needsRefund(): bool
    {
        return $this->status === self::CANCELLED && $this->paid_at !== null && $this->total > 0 && $this->refunded_at === null;
    }
}
