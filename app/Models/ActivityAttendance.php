<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityAttendance extends Model
{
    protected $fillable = [
        'activity_id',
        'youth_profile_id',
        'activity_registration_id',
        'recorded_by',
        'method',
        'attended_at',
        'remarks',
        'latitude',
        'longitude',
        'location_accuracy',
    ];

    /** Staff scanned the youth's event pass. */
    public const METHOD_QR = 'qr';

    /** Staff typed the reference code or used the youth directory. */
    public const METHOD_MANUAL = 'manual';

    /** Youth scanned the event QR shown by staff from their own device. */
    public const METHOD_SELF_QR = 'self_qr';

    public const METHODS = [self::METHOD_QR, self::METHOD_MANUAL, self::METHOD_SELF_QR];

    protected function casts(): array
    {
        return [
            'attended_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_accuracy' => 'float',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function youthProfile(): BelongsTo
    {
        return $this->belongsTo(YouthProfile::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(ActivityRegistration::class, 'activity_registration_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
