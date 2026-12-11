<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\CorrectActivityAttendanceRequest;
use App\Http\Requests\RecordActivityAttendanceRequest;
use App\Models\Activity;
use App\Models\ActivityAttendance;
use App\Models\ActivityLog;
use App\Models\ActivityRegistration;
use App\Models\YouthProfile;
use App\Services\ActivityAttendanceService;
use App\Services\ActivityCheckinTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StaffActivityAttendanceController extends Controller
{
    /** Shown as the recorder when a user has no name; the admin console overrides it. */
    protected string $actorLabel = 'Staff';

    public function __construct(
        protected ActivityAttendanceService $attendanceService
    ) {}

    /**
     * Inertia page for this console. The admin console extends this controller and
     * renders its own copies of the pages.
     */
    protected function page(string $name): string
    {
        return "staff/events-activities/staff-{$name}";
    }

    /**
     * Dedicated attendance interface for an activity.
     */
    public function index(int $id): Response
    {
        $activity = Activity::with('category:id,name')->findOrFail($id);
        $summary = $this->attendanceService->getSummary($activity);

        return Inertia::render($this->page('activity-attendance-page'), [
            'activity' => [
                'id' => $activity->id,
                'title' => $activity->title,
                'slug' => $activity->slug,
                'status' => $activity->status,
                'starts_at' => optional($activity->starts_at)->toIso8601String(),
                'ends_at' => optional($activity->ends_at)->toIso8601String(),
                'venue_name' => $activity->venue_name,
                'venue_address' => $activity->venue_address,
                'capacity' => $activity->capacity,
                'category_name' => $activity->category?->name,
                'has_ended' => $activity->hasEnded(),
                'has_venue_pin' => $activity->hasVenuePin(),
                'checkin_radius_meters' => $activity->checkin_radius_meters,
            ],
            'initialSummary' => $summary,
        ]);
    }

    /**
     * Official printable report of youth event attendance (all, attended, unattended).
     */
    public function printReport(Request $request, int $id): Response
    {
        $activity = Activity::with('category:id,name')->findOrFail($id);
        $filter = strtolower(trim((string) $request->query('filter', 'all')));
        if (! in_array($filter, ['all', 'attended', 'unattended'], true)) {
            $filter = 'all';
        }

        // Map all recorded attendances by youth_profile_id so we catch both linked and direct check-ins
        $attendancesByYouth = $activity->attendances()
            ->with(['youthProfile.barangay', 'recordedBy'])
            ->get()
            ->keyBy('youth_profile_id');

        $registrations = $activity->registrations()
            ->where('status', 'approved')
            ->with(['youthProfile.barangay', 'attendance.recordedBy'])
            ->get();

        $rowsByYouthId = collect();

        foreach ($registrations as $reg) {
            $youth = $reg->youthProfile;
            if (! $youth) {
                continue;
            }

            $attendance = $reg->attendance ?? $attendancesByYouth->get($youth->id);
            $fullName = trim(implode(' ', array_filter([
                $youth->lname ? "{$youth->lname}," : null,
                $youth->fname,
                $youth->mname,
                $youth->suffix,
            ]))) ?: 'Unknown Youth';

            $rowsByYouthId->put($youth->id, [
                'youth_profile_id' => $youth->id,
                'reference_code' => $youth->reference_code,
                'full_name' => $fullName,
                'sort_name' => strtolower("{$youth->lname} {$youth->fname}"),
                'sex' => $youth->sex,
                'mobile_number' => $youth->mobile_number,
                'email' => $youth->email,
                'barangay' => $youth->barangay?->brgyDesc ?? $youth->brgyCode ?? '—',
                'school_name' => $youth->school_name,
                'program' => $youth->program,
                'year' => $youth->year,
                'registered_at' => optional($reg->registered_at)->toIso8601String(),
                'has_attended' => $attendance !== null,
                'method' => $attendance?->method,
                'attended_at' => optional($attendance?->attended_at)->toIso8601String(),
                'remarks' => $attendance?->remarks,
                'recorded_by_name' => $attendance
                    ? (trim("{$attendance->recordedBy?->fname} {$attendance->recordedBy?->lname}") ?: ($attendance->recordedBy?->username ?? $this->actorLabel))
                    : null,
            ]);
        }

        // Include any attendee record whose registration might not have been in the loop above
        foreach ($attendancesByYouth as $youthId => $attendance) {
            if ($rowsByYouthId->has($youthId)) {
                continue;
            }

            $youth = $attendance->youthProfile;
            $fullName = trim(implode(' ', array_filter([
                $youth?->lname ? "{$youth->lname}," : null,
                $youth?->fname,
                $youth?->mname,
                $youth?->suffix,
            ]))) ?: 'Unknown Youth';

            $rowsByYouthId->put($youthId, [
                'youth_profile_id' => $youthId,
                'reference_code' => $youth?->reference_code,
                'full_name' => $fullName,
                'sort_name' => strtolower(($youth?->lname ?? '') . ' ' . ($youth?->fname ?? '')),
                'sex' => $youth?->sex,
                'mobile_number' => $youth?->mobile_number,
                'email' => $youth?->email,
                'barangay' => $youth?->barangay?->brgyDesc ?? $youth?->brgyCode ?? '—',
                'school_name' => $youth?->school_name,
                'program' => $youth?->program,
                'year' => $youth?->year,
                'registered_at' => null,
                'has_attended' => true,
                'method' => $attendance->method,
                'attended_at' => optional($attendance->attended_at)->toIso8601String(),
                'remarks' => $attendance->remarks,
                'recorded_by_name' => trim("{$attendance->recordedBy?->fname} {$attendance->recordedBy?->lname}") ?: ($attendance->recordedBy?->username ?? $this->actorLabel),
            ]);
        }

        $records = $rowsByYouthId->sortBy('sort_name')->values();
        $totalRegistered = $records->count();
        $attendedCount = $records->where('has_attended', true)->count();
        $unattendedCount = $records->where('has_attended', false)->count();
        $attendanceRate = $totalRegistered > 0 ? round(($attendedCount / $totalRegistered) * 100, 1) : 0;

        $staffUser = $request->user();
        $preparedBy = trim(implode(' ', array_filter([$staffUser?->fname, $staffUser?->mname, $staffUser?->lname]))) ?: ($staffUser?->username ?? 'MYDO Staff Officer');

        return Inertia::render($this->page('activity-attendance-print-page'), [
            'activity' => [
                'id' => $activity->id,
                'title' => $activity->title,
                'slug' => $activity->slug,
                'status' => $activity->status,
                'starts_at' => optional($activity->starts_at)->toIso8601String(),
                'ends_at' => optional($activity->ends_at)->toIso8601String(),
                'venue_name' => $activity->venue_name,
                'venue_address' => $activity->venue_address,
                'capacity' => $activity->capacity,
                'category_name' => $activity->category?->name,
            ],
            'summary' => [
                'total_registered' => $totalRegistered,
                'attended_count' => $attendedCount,
                'unattended_count' => $unattendedCount,
                'attendance_rate' => $attendanceRate,
            ],
            'records' => $records,
            'initialFilter' => $filter,
            'generatedAt' => now('Asia/Manila')->format('M d, Y h:i A'),
            'preparedBy' => $preparedBy,
        ]);
    }

    /**
     * Real-time attendance data, summary, and attendee list.
     */
    public function data(Request $request, int $id): JsonResponse
    {
        $activity = Activity::findOrFail($id);

        $search = $request->query('search');
        $method = $request->query('method');
        $perPage = (int) $request->query('per_page', 20);

        $summary = $this->attendanceService->getSummary($activity);
        $attendances = $this->attendanceService->getAttendanceList($activity, $search, $method, $perPage);

        // Format rows for the client
        $items = collect($attendances->items())->map(function ($record) use ($activity) {
            $youth = $record->youthProfile;

            return [
                'id' => $record->id,
                'youth_profile_id' => $record->youth_profile_id,
                'reference_code' => $youth?->reference_code,
                'student_id' => $youth?->student_id,
                'full_name' => trim(implode(' ', array_filter([$youth?->fname, $youth?->mname, $youth?->lname, $youth?->suffix]))) ?: 'Unknown youth',
                'email' => $youth?->email,
                'mobile_number' => $youth?->mobile_number,
                'barangay' => $youth?->brgyCode,
                'method' => $record->method,
                'attended_at' => optional($record->attended_at)->toIso8601String(),
                'remarks' => $record->remarks,
                'recorded_by_name' => $record->method === ActivityAttendance::METHOD_SELF_QR
                    ? 'Self check-in'
                    : (trim("{$record->recordedBy?->fname} {$record->recordedBy?->lname}") ?: ($record->recordedBy?->username ?? $this->actorLabel)),
                'latitude' => $record->latitude,
                'longitude' => $record->longitude,
                'location_accuracy' => $record->location_accuracy,
                'distance_from_venue' => $record->latitude !== null && $record->longitude !== null
                    ? $activity->distanceFromVenue($record->latitude, $record->longitude)
                    : null,
            ];
        });

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'attendances' => [
                'data' => $items,
                'current_page' => $attendances->currentPage(),
                'last_page' => $attendances->lastPage(),
                'total' => $attendances->total(),
                'per_page' => $attendances->perPage(),
            ],
        ]);
    }

    /**
     * Current rotating event QR payload that youth scan to check themselves in.
     */
    public function selfCheckinToken(int $id, ActivityCheckinTokenService $tokens): JsonResponse
    {
        $activity = Activity::findOrFail($id);

        if (in_array($activity->status, ['cancelled', 'draft'], true) || $activity->hasEnded()) {
            return response()->json([
                'success' => false,
                'message' => 'Self check-in is not available for this activity.',
            ], 422);
        }

        return response()->json(['success' => true, ...$tokens->issue($activity)]);
    }

    /**
     * Unified endpoint to record attendance via QR scan or manual reference code.
     */
    public function record(RecordActivityAttendanceRequest $request, int $id): JsonResponse
    {
        $activity = Activity::findOrFail($id);

        $attendance = $this->attendanceService->recordAttendance(
            $activity,
            $request->validated('reference_code'),
            $request->validated('method'),
            $request->user(),
            $request->validated('remarks')
        );

        $youth = $attendance->youthProfile;
        $fullName = trim(implode(' ', array_filter([$youth?->fname, $youth?->mname, $youth?->lname, $youth?->suffix]))) ?: 'Youth Member';

        return response()->json([
            'success' => true,
            'message' => "Attendance recorded for {$fullName}.",
            'data' => [
                'id' => $attendance->id,
                'youth_profile_id' => $youth?->id,
                'reference_code' => $youth?->reference_code,
                'student_id' => $youth?->student_id,
                'full_name' => $fullName,
                'email' => $youth?->email,
                'barangay' => $youth?->brgyCode,
                'method' => $attendance->method,
                'attended_at' => optional($attendance->attended_at)->toIso8601String(),
            ],
            'summary' => $this->attendanceService->getSummary($activity),
        ], 201);
    }

    /**
     * Remove an attendance record with administrative audit logging.
     */
    public function destroy(CorrectActivityAttendanceRequest $request, int $id, int $attendanceId): JsonResponse
    {
        $activity = Activity::findOrFail($id);

        $this->attendanceService->removeAttendanceWithAudit(
            $activity,
            $attendanceId,
            $request->user(),
            $request->validated('reason')
        );

        return response()->json([
            'success' => true,
            'message' => 'Attendance record removed successfully.',
            'summary' => $this->attendanceService->getSummary($activity),
        ]);
    }

    /**
     * Browse approved youth profiles to manually add to the event or manage attendance.
     */
    public function youthDirectory(Request $request, int $id): JsonResponse
    {
        $activity = Activity::findOrFail($id);
        $search = trim((string) $request->query('search', ''));
        $filter = strtolower(trim((string) $request->query('filter', 'all')));
        $perPage = max(5, min(50, (int) $request->query('per_page', 10)));

        $query = YouthProfile::query()
            ->where('role', 'youth')
            ->where('status', 'approved')
            ->where('is_active', true)
            ->with([
                'barangay:brgyCode,brgyDesc',
                'activityRegistrations' => fn ($q) => $q->where('activity_id', $activity->id),
                'activityAttendances' => fn ($q) => $q->where('activity_id', $activity->id),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('fname', 'like', "%{$search}%")
                    ->orWhere('lname', 'like', "%{$search}%")
                    ->orWhere('mname', 'like', "%{$search}%")
                    ->orWhere('reference_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('school_name', 'like', "%{$search}%")
                    ->orWhereHas('barangay', fn ($bq) => $bq->where('brgyDesc', 'like', "%{$search}%"));
            });
        }

        if ($filter === 'attended') {
            $query->whereHas('activityAttendances', fn ($q) => $q->where('activity_id', $activity->id));
        } elseif ($filter === 'unattended') {
            $query->whereHas('activityRegistrations', fn ($q) => $q->where('activity_id', $activity->id)->where('status', 'approved'))
                ->whereDoesntHave('activityAttendances', fn ($q) => $q->where('activity_id', $activity->id));
        } elseif ($filter === 'registered') {
            $query->whereHas('activityRegistrations', fn ($q) => $q->where('activity_id', $activity->id)->whereIn('status', ['pending', 'approved']));
        } elseif ($filter === 'unregistered') {
            $query->whereDoesntHave('activityRegistrations', fn ($q) => $q->where('activity_id', $activity->id)->whereIn('status', ['pending', 'approved']));
        }

        $paginator = $query->orderBy('lname')->orderBy('fname')->paginate($perPage);

        $items = collect($paginator->items())->map(function (YouthProfile $youth) {
            $reg = $youth->activityRegistrations->first();
            $att = $youth->activityAttendances->first();

            return [
                'id' => $youth->id,
                'reference_code' => $youth->reference_code,
                'full_name' => trim(implode(' ', array_filter([
                    $youth->lname ? "{$youth->lname}," : null,
                    $youth->fname,
                    $youth->mname,
                    $youth->suffix,
                ]))) ?: 'Youth Member',
                'email' => $youth->email,
                'mobile_number' => $youth->mobile_number,
                'barangay' => $youth->barangay?->brgyDesc ?? $youth->brgyCode ?? '—',
                'school_name' => $youth->school_name,
                'program' => $youth->program,
                'year' => $youth->year,
                'registration_status' => $reg?->status,
                'has_attended' => $att !== null,
                'attendance_id' => $att?->id,
                'attended_at' => optional($att?->attended_at)->toIso8601String(),
                'attendance_method' => $att?->method,
            ];
        });

        return response()->json([
            'success' => true,
            'youth' => [
                'data' => $items,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Manually register a youth into the event and/or mark their attendance present.
     */
    public function manualAddYouth(Request $request, int $id, int $youthId): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:attend,register'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $mode = $validated['mode'] ?? 'attend';
        $actor = $request->user();

        $activity = Activity::findOrFail($id);
        if (in_array($activity->status, ['cancelled', 'draft'], true)) {
            return response()->json([
                'success' => false,
                'message' => "Cannot modify participants or attendance while this activity is {$activity->status}.",
            ], 422);
        }

        if ($activity->hasEnded()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot add participants or record attendance: this activity has already ended.',
            ], 422);
        }

        $youth = YouthProfile::where('role', 'youth')->findOrFail($youthId);
        $fullName = trim(implode(' ', array_filter([$youth->fname, $youth->mname, $youth->lname, $youth->suffix]))) ?: 'Youth Member';

        DB::transaction(function () use ($activity, $youth, $mode, $actor, $validated, $fullName) {
            $lockedActivity = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();

            $registration = ActivityRegistration::where('activity_id', $lockedActivity->id)
                ->where('youth_profile_id', $youth->id)
                ->lockForUpdate()
                ->first();

            if (! $registration) {
                $registration = ActivityRegistration::create([
                    'activity_id' => $lockedActivity->id,
                    'youth_profile_id' => $youth->id,
                    'status' => 'approved',
                    'registered_at' => now('UTC'),
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now('UTC'),
                ]);
            } elseif ($registration->status !== 'approved') {
                $registration->update([
                    'status' => 'approved',
                    'cancelled_at' => null,
                    'rejection_reason' => null,
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now('UTC'),
                ]);
            }

            if ($mode === 'attend') {
                $attendance = ActivityAttendance::where('activity_id', $lockedActivity->id)
                    ->where('youth_profile_id', $youth->id)
                    ->lockForUpdate()
                    ->first();

                if (! $attendance) {
                    $attendance = ActivityAttendance::create([
                        'activity_id' => $lockedActivity->id,
                        'youth_profile_id' => $youth->id,
                        'activity_registration_id' => $registration->id,
                        'recorded_by' => $actor?->id,
                        'method' => 'manual',
                        'attended_at' => now('UTC'),
                        'remarks' => trim((string) ($validated['remarks'] ?? '')) ?: 'Manually added via Youth Directory',
                    ]);

                    ActivityLog::create([
                        'user_id' => $actor?->id,
                        'actor_name' => trim("{$actor?->fname} {$actor?->lname}") ?: ($actor?->username ?? $this->actorLabel),
                        'actor_role' => $actor?->role ?? 'staff',
                        'action' => 'activity_attendance.manual_added',
                        'description' => "Manually added {$fullName} to attendance for activity \"{$lockedActivity->title}\".",
                        'subject_type' => ActivityAttendance::class,
                        'subject_id' => $attendance->id,
                        'old_values' => null,
                        'new_values' => $attendance->toArray(),
                        'metadata' => [
                            'activity_id' => $lockedActivity->id,
                            'youth_profile_id' => $youth->id,
                            'reference_code' => $youth->reference_code,
                        ],
                        'ip_address' => request()->ip(),
                        'user_agent' => request()->userAgent(),
                        'created_at' => now(),
                    ]);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => $mode === 'register'
                ? "{$fullName} has been added to the event participants."
                : "{$fullName} has been added and marked present for this event.",
            'summary' => $this->attendanceService->getSummary($activity->fresh()),
        ]);
    }

    /**
     * Remove a youth's attendance record or remove them from the event registration.
     */
    public function manualRemoveYouth(Request $request, int $id, int $youthId): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', 'string', 'in:attendance,event'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $scope = $validated['scope'] ?? 'attendance';
        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Manually removed by staff via Youth Attendance Directory';
        $actor = $request->user();

        $activity = Activity::findOrFail($id);
        $youth = YouthProfile::findOrFail($youthId);
        $fullName = trim(implode(' ', array_filter([$youth->fname, $youth->mname, $youth->lname, $youth->suffix]))) ?: 'Youth Member';

        $attendance = ActivityAttendance::where('activity_id', $activity->id)
            ->where('youth_profile_id', $youth->id)
            ->first();

        if ($attendance) {
            $this->attendanceService->removeAttendanceWithAudit($activity, $attendance->id, $actor, $reason);
        }

        if ($scope === 'event') {
            $registration = ActivityRegistration::where('activity_id', $activity->id)
                ->where('youth_profile_id', $youth->id)
                ->first();

            if ($registration && $registration->status !== 'cancelled') {
                $registration->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now('UTC'),
                    'reviewed_by' => $actor?->id,
                    'reviewed_at' => now('UTC'),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $scope === 'event'
                ? "{$fullName} has been removed from this event."
                : "Attendance removed for {$fullName}.",
            'summary' => $this->attendanceService->getSummary($activity->fresh()),
        ]);
    }
}
