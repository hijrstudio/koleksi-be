<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventParticipant extends Model
{
    public const ADULT = 'adult';

    public const CHILD = 'child';

    public const TODDLER = 'toddler';

    /** Kegiatan dengan satu harga per orang: usia tidak ditanyakan. */
    public const GENERAL = 'general';

    public const LABELS = [self::GENERAL => 'Umum', self::ADULT => 'Dewasa', self::CHILD => 'Anak', self::TODDLER => 'Balita'];

    public const SHIRT_SIZES = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];

    protected $fillable = ['name', 'category', 'age', 'price', 'shirt_size'];

    protected function casts(): array
    {
        return ['age' => 'integer', 'price' => 'integer'];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }
}
