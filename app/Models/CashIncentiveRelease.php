<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashIncentiveRelease extends Model
{
    use HasFactory;

    protected $fillable = [
        'program_id',
        'beneficiary_id',
        'amount',
        'status',
        'scheduled_release_date',
        'actual_release_date',
        'acknowledgment_reference',
        'supporting_document_path',
        'released_by_user_id',
        'remarks',
        'cancellation_reason',
        'cancelled_by_user_id',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'scheduled_release_date' => 'date',
            'actual_release_date' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CashIncentiveProgram::class, 'program_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(CashIncentiveBeneficiary::class, 'beneficiary_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(CashIncentiveStatusHistory::class, 'release_id');
    }

    /**
     * Cash actually released to a youth, optionally ignoring one program.
     * A youth may receive a cash incentive from one program only.
     */
    public function scopeReleasedToYouth(Builder $query, int $youthProfileId, ?int $exceptProgramId = null): Builder
    {
        return $query->where('status', 'released')
            ->whereHas('beneficiary', fn ($b) => $b->where('youth_profile_id', $youthProfileId))
            ->when($exceptProgramId, fn ($q) => $q->where('program_id', '!=', $exceptProgramId));
    }

    /**
     * The release this youth already received from a program other than the given one, if any.
     */
    public static function receivedInOtherProgram(int $youthProfileId, int $programId): ?self
    {
        return static::releasedToYouth($youthProfileId, $programId)
            ->with('program')
            ->latest('actual_release_date')
            ->first();
    }

    /**
     * Error shown when a youth who was already paid by another program is added or paid again.
     */
    public function otherProgramMessage(string $youthName): string
    {
        $title = $this->program?->title ?? 'another program';
        $date = $this->actual_release_date?->format('M d, Y');

        return "{$youthName} already received a cash incentive from \"{$title}\"" .
            ($date ? " on {$date}" : '') .
            ' and cannot receive from another program.';
    }
}
