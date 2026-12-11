<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    /** Allowed range and default for the self check-in radius around the venue pin. */
    public const MIN_CHECKIN_RADIUS = 50;

    public const MAX_CHECKIN_RADIUS = 5000;

    public const DEFAULT_CHECKIN_RADIUS = 200;

    protected $fillable = [
        'activity_category_id',
        'created_by',
        'title',
        'slug',
        'summary',
        'description',
        'cover_image_path',
        'venue_name',
        'venue_address',
        'venue_latitude',
        'venue_longitude',
        'checkin_radius_meters',
        'starts_at',
        'ends_at',
        'registration_opens_at',
        'registration_closes_at',
        'capacity',
        'requires_registration',
        'requires_approval',
        'eligibility_notes',
        'requirements',
        'status',
        'published_at',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'registration_opens_at' => 'immutable_datetime',
            'registration_closes_at' => 'immutable_datetime',
            'capacity' => 'integer',
            'requires_registration' => 'boolean',
            'is_featured' => 'boolean',
            'venue_latitude' => 'float',
            'venue_longitude' => 'float',
            'checkin_radius_meters' => 'integer',
        ];
    }

    public function hasVenuePin(): bool
    {
        return $this->venue_latitude !== null && $this->venue_longitude !== null;
    }

    /**
     * Straight-line distance in meters from the venue pin (haversine), or null
     * when the event has no pin.
     */
    public function distanceFromVenue(float $latitude, float $longitude): ?float
    {
        if (! $this->hasVenuePin()) {
            return null;
        }

        $earthRadius = 6371000;
        $dLat = deg2rad($latitude - $this->venue_latitude);
        $dLng = deg2rad($longitude - $this->venue_longitude);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->venue_latitude)) * cos(deg2rad($latitude)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Whether the activity is already over: past its end time, or past the
     * end of its start day when no end time is set.
     */
    public function hasEnded(): bool
    {
        $end = $this->ends_at ?? $this->starts_at?->endOfDay();

        return $end !== null && $end->isPast();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ActivityRegistration::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ActivityAttendance::class);
    }

    public function skEvidences(): HasMany
    {
        return $this->hasMany(SkActivityEvidence::class);
    }
}
