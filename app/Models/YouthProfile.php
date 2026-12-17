<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;


class YouthProfile extends Authenticatable
{
    use Notifiable;

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $fillable = [
        'student_id',
        'reference_code',
        'email',
        'lname',
        'fname',
        'mname',
        'suffix',
        'birth_date',
        'sex',
        'civil_status',
        'mobile_number',
        'provCode',
        'citymunCode',
        'brgyCode',
        'street_address',
        'zip_code',
        'school_name',
        'school_address',
        'program',
        'year',
        'previous_semester_gwa',
        'guardian_name',
        'guardian_contact_number',
        'monthly_family_income',
        'coe_path',
        'cog_path',
        'cedula_path',
        'school_id_path',
        'proof_of_income_path',
        'psa_path',
        'password',
        'role',
        'sk_position',
        'status',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'email_verified_at',
        'is_active',
        'is_graduated',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'year' => 'integer',
            'previous_semester_gwa' => 'decimal:2',
            'monthly_family_income' => 'decimal:2',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Staff or admin who rejected this registration. */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }


    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'provCode', 'provCode');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'citymunCode', 'citymunCode');
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'brgyCode', 'brgyCode');
    }

    public function scholarshipApplications(): HasMany
    {
        return $this->hasMany(ScholarshipApplication::class);
    }

    public function activityRegistrations(): HasMany
    {
        return $this->hasMany(ActivityRegistration::class);
    }

    public function activityAttendances(): HasMany
    {
        return $this->hasMany(ActivityAttendance::class);
    }

    public function cashIncentiveBeneficiaries(): HasMany
    {
        return $this->hasMany(CashIncentiveBeneficiary::class, 'youth_profile_id');
    }

    public function skActivityEvidences(): HasMany
    {
        return $this->hasMany(SkActivityEvidence::class, 'youth_profile_id');
    }

    public function dashboardRoute(): string
    {
        return $this->role === 'sk'
            ? 'sk.dashboard.index'
            : 'youth.youth-dashboard.index';
    }

    protected static function booted(): void
    {
        static::creating(function (YouthProfile $profile) {
            if (empty($profile->reference_code)) {
                $prefix = $profile->role === 'sk' ? 'SK' : 'YD';
                $profile->reference_code = static::generateUniqueReferenceCode($prefix);
            }
        });
    }

    public static function generateUniqueReferenceCode(string $prefix = 'YD'): string
    {
        do {
            $code = $prefix . '-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4));
        } while (static::where('reference_code', $code)->exists());

        return $code;
    }
}
