<?php

namespace App\Http\Controllers\Staff\CashIncentives;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashIncentives\StoreCashIncentiveProgramRequest;
use App\Http\Requests\CashIncentives\UpdateCashIncentiveProgramRequest;
use App\Models\Barangay;
use App\Models\CashIncentiveBeneficiary;
use App\Models\CashIncentiveProgram;
use App\Models\CashIncentiveRelease;
use App\Models\YouthProfile;
use App\Services\CashIncentives\BeneficiarySelectionService;
use App\Services\CashIncentives\ProgramManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffCashIncentiveProgramController extends Controller
{
    /** Console this controller serves: route-name prefix and page folder. The admin console overrides it. */
    protected string $area = 'staff';

    public function __construct(
        protected ProgramManagementService $programService,
        protected BeneficiarySelectionService $selectionService
    ) {}

    protected function page(string $name): string
    {
        return "{$this->area}/cash-incentives/{$this->area}-{$name}";
    }

    public function index(Request $request): Response
    {
        $year = $request->input('funding_year');
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $query = CashIncentiveProgram::query()
            ->with(['createdBy'])
            ->withCount([
                'beneficiaries as total_beneficiaries_count',
                'beneficiaries as approved_beneficiaries_count' => fn($q) => $q->where('status', 'approved'),
                'releases as released_count' => fn($q) => $q->where('status', 'released'),
            ]);

        if (!empty($year)) {
            $query->where('funding_year', (int) $year);
        }

        if (!empty($status)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $programs = $query->latest()->paginate(10)->through(function ($program) {
            $releasedAmount = (float) $program->releases()->where('status', 'released')->sum('amount');
            $allocatedBudget = (float) $program->allocated_budget;

            return [
                'id' => $program->id,
                'code' => $program->code,
                'title' => $program->title,
                'description' => $program->description,
                'funding_year' => $program->funding_year,
                'amount_per_beneficiary' => (float) $program->amount_per_beneficiary,
                'allocated_budget' => $allocatedBudget,
                'max_beneficiaries' => $program->max_beneficiaries,
                'status' => $program->status,
                'selection_start_date' => $program->selection_start_date?->format('Y-m-d'),
                'selection_end_date' => $program->selection_end_date?->format('Y-m-d'),
                'release_start_date' => $program->release_start_date?->format('Y-m-d'),
                'release_end_date' => $program->release_end_date?->format('Y-m-d'),
                'created_at' => $program->created_at->format('M d, Y'),
                'total_beneficiaries_count' => $program->total_beneficiaries_count,
                'approved_beneficiaries_count' => $program->approved_beneficiaries_count,
                'released_count' => $program->released_count,
                'released_amount' => $releasedAmount,
                'remaining_budget' => max(0, $allocatedBudget - $releasedAmount),
                'budget_utilization_rate' => $allocatedBudget > 0 ? round(($releasedAmount / $allocatedBudget) * 100, 1) : 0,
            ];
        });

        // Global KPI Stats
        $allPrograms = CashIncentiveProgram::all();
        $totalAllocated = (float) $allPrograms->sum('allocated_budget');
        $totalReleased = (float) \App\Models\CashIncentiveRelease::where('status', 'released')->sum('amount');
        $totalApproved = \App\Models\CashIncentiveBeneficiary::where('status', 'approved')->count();
        $totalDisbursedCount = \App\Models\CashIncentiveRelease::where('status', 'released')->count();

        return Inertia::render($this->page('cash-incentives-index-page'), [
            'programs' => $programs,
            'filters' => [
                'funding_year' => $year,
                'status' => $status,
                'search' => $search,
            ],
            'kpi' => [
                'total_programs' => $allPrograms->count(),
                'active_programs' => $allPrograms->where('status', 'active')->count(),
                'total_allocated_budget' => $totalAllocated,
                'total_released_amount' => $totalReleased,
                'remaining_balance' => max(0, $totalAllocated - $totalReleased),
                'total_approved_beneficiaries' => $totalApproved,
                'total_disbursed_count' => $totalDisbursedCount,
            ],
            'available_years' => CashIncentiveProgram::distinct()->pluck('funding_year')->sortDesc()->values(),
        ]);
    }

    public function store(StoreCashIncentiveProgramRequest $request)
    {
        $program = $this->programService->createProgram($request->validated(), $request->user());

        return redirect()->route("{$this->area}.cash-incentives.show", $program->id)
            ->with('success', "Cash incentive program '{$program->title}' created successfully.");
    }

    public function show(CashIncentiveProgram $program): Response
    {
        $summary = $this->programService->getProgramSummary($program);

        // Load beneficiaries with relations
        $beneficiaries = $program->beneficiaries()
            ->with([
                'youthProfile',
                'youthProfile.barangay',
                'selectedBy',
                'reviewedBy',
                'release',
                'release.releasedBy',
            ])
            ->latest('id')
            ->get()
            ->map(fn (CashIncentiveBeneficiary $b) => $this->beneficiaryRow($b));

        // Barangays list for filtering
        $barangays = Barangay::select('brgyCode', 'brgyDesc')
            ->orderBy('brgyDesc')
            ->limit(100)
            ->get();

        return Inertia::render($this->page('cash-incentive-program-show-page'), [
            'program' => [
                'id' => $program->id,
                'code' => $program->code,
                'title' => $program->title,
                'description' => $program->description,
                'funding_year' => $program->funding_year,
                'amount_per_beneficiary' => (float) $program->amount_per_beneficiary,
                'allocated_budget' => (float) $program->allocated_budget,
                'max_beneficiaries' => $program->max_beneficiaries,
                'selection_start_date' => $program->selection_start_date?->format('Y-m-d'),
                'selection_end_date' => $program->selection_end_date?->format('Y-m-d'),
                'release_start_date' => $program->release_start_date?->format('Y-m-d'),
                'release_end_date' => $program->release_end_date?->format('Y-m-d'),
                'status' => $program->status,
                'created_at' => $program->created_at->format('M d, Y'),
            ],
            'summary' => $summary,
            'beneficiaries' => $beneficiaries,
            'barangays' => $barangays,
        ]);
    }

    /**
     * Student list for the program page: every youth who attended at least one
     * event (plus anyone already in this program), with their beneficiary record
     * for this program when they have one. Paginated and filtered server-side.
     */
    public function students(Request $request, CashIncentiveProgram $program): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $brgyCode = $request->input('brgy_code');
        $membership = $request->input('membership', 'all');
        $perPage = max(5, min(50, (int) $request->input('per_page', 10)));

        $inProgram = fn ($q) => $q->where('program_id', $program->id);

        $query = YouthProfile::query()
            ->where('is_active', true)
            ->where(function ($q) use ($inProgram) {
                $q->whereHas('activityAttendances')
                    ->orWhereHas('cashIncentiveBeneficiaries', $inProgram);
            })
            ->with([
                'barangay',
                'cashIncentiveBeneficiaries' => fn ($q) => $q->where('program_id', $program->id)->with([
                    'youthProfile.barangay', 'selectedBy', 'reviewedBy', 'release.releasedBy',
                ]),
            ])
            ->withCount([
                'activityAttendances as events_attended_count',
                'activityRegistrations as events_joined_count' => fn ($q) => $q->where('status', 'approved'),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('lname', 'like', "%{$search}%")
                    ->orWhere('fname', 'like', "%{$search}%")
                    ->orWhere('reference_code', 'like', "%{$search}%")
                    ->orWhere('student_id', 'like', "%{$search}%")
                    ->orWhere('school_name', 'like', "%{$search}%")
                    ->orWhereHas('barangay', fn ($b) => $b->where('brgyDesc', 'like', "%{$search}%"));
            });
        }

        if (! empty($brgyCode)) {
            $query->where('brgyCode', $brgyCode);
        }

        match ($membership) {
            'in_program' => $query->whereHas('cashIncentiveBeneficiaries', $inProgram),
            'not_in_program' => $query->whereDoesntHave('cashIncentiveBeneficiaries', $inProgram),
            'released' => $query->whereHas('cashIncentiveBeneficiaries', fn ($q) => $q->where('program_id', $program->id)
                ->whereHas('release', fn ($r) => $r->where('status', 'released'))),
            'pending' => $query->whereHas('cashIncentiveBeneficiaries', fn ($q) => $q->where('program_id', $program->id)
                ->whereDoesntHave('release', fn ($r) => $r->where('status', 'released'))),
            default => null,
        };

        $paginator = $query->orderBy('lname')->orderBy('fname')->paginate($perPage);

        // Youth on this page who were already paid by another program; they cannot receive again.
        $paidElsewhere = CashIncentiveRelease::query()
            ->where('status', 'released')
            ->where('program_id', '!=', $program->id)
            ->whereHas('beneficiary', fn ($b) => $b->whereIn('youth_profile_id', collect($paginator->items())->pluck('id')))
            ->with(['program:id,title', 'beneficiary:id,youth_profile_id'])
            ->get()
            ->keyBy(fn (CashIncentiveRelease $r) => $r->beneficiary->youth_profile_id);

        $rows = collect($paginator->items())->map(function (YouthProfile $youth) use ($paidElsewhere) {
            $beneficiary = $youth->cashIncentiveBeneficiaries->first();
            $otherRelease = $paidElsewhere->get($youth->id);

            return [
                'youth_profile_id' => $youth->id,
                'reference_code' => $youth->reference_code,
                'student_id' => $youth->student_id,
                'full_name' => trim(implode(' ', array_filter([$youth->fname, $youth->mname, $youth->lname, $youth->suffix]))),
                'barangay' => $youth->barangay?->brgyDesc ?? 'N/A',
                'school_name' => $youth->school_name ?: 'N/A',
                'program' => $youth->program ?: 'N/A',
                'educational_status' => $this->selectionService->resolveEducationalStatus($youth),
                'events_attended_count' => (int) $youth->events_attended_count,
                'events_joined_count' => (int) $youth->events_joined_count,
                'beneficiary' => $beneficiary ? $this->beneficiaryRow($beneficiary) : null,
                'received_other_program' => $otherRelease ? [
                    'program_id' => $otherRelease->program_id,
                    'program_title' => $otherRelease->program?->title,
                    'released_at' => $otherRelease->actual_release_date?->format('M d, Y'),
                ] : null,
            ];
        });

        return response()->json([
            'data' => $rows,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    /**
     * Shape a beneficiary (with its youth and release) for the program page.
     */
    private function beneficiaryRow(CashIncentiveBeneficiary $b): array
    {
        $youth = $b->youthProfile;
        $release = $b->release;

        return [
            'id' => $b->id,
            'youth_profile_id' => $b->youth_profile_id,
            'status' => $b->status,
            'selected_at' => $b->selected_at?->format('M d, Y h:i A'),
            'selected_by' => $b->selectedBy ? ($b->selectedBy->fname . ' ' . $b->selectedBy->lname) : null,
            'reviewed_at' => $b->reviewed_at?->format('M d, Y h:i A'),
            'reviewed_by' => $b->reviewedBy ? ($b->reviewedBy->fname . ' ' . $b->reviewedBy->lname) : null,
            'rejection_reason' => $b->rejection_reason,
            'remarks' => $b->remarks,

            // Youth demographics
            'reference_code' => $youth?->reference_code,
            'student_id' => $youth?->student_id,
            'full_name' => trim(implode(' ', array_filter([$youth?->fname, $youth?->mname, $youth?->lname, $youth?->suffix]))),
            'sex' => $youth?->sex,
            'civil_status' => $youth?->civil_status,
            'mobile_number' => $youth?->mobile_number,
            'email' => $youth?->email,
            'monthly_family_income' => $youth?->monthly_family_income,
            'barangay' => $b->historical_brgy_name ?: ($youth?->barangay?->brgyDesc ?? 'N/A'),
            'school_name' => $b->historical_school_name ?: ($youth?->school_name ?? 'N/A'),
            'program' => $b->historical_program ?: ($youth?->program ?? 'N/A'),
            'educational_status' => $b->historical_educational_status,

            // Release info
            'release' => $release ? [
                'id' => $release->id,
                'status' => $release->status,
                'amount' => (float) $release->amount,
                'scheduled_release_date' => $release->scheduled_release_date?->format('Y-m-d'),
                'actual_release_date' => $release->actual_release_date?->format('M d, Y h:i A'),
                'acknowledgment_reference' => $release->acknowledgment_reference,
                'supporting_document_url' => $release->supporting_document_path ? asset('storage/' . $release->supporting_document_path) : null,
                'released_by' => $release->releasedBy ? ($release->releasedBy->fname . ' ' . $release->releasedBy->lname) : null,
                'remarks' => $release->remarks,
                'cancellation_reason' => $release->cancellation_reason,
            ] : null,
        ];
    }

    public function update(UpdateCashIncentiveProgramRequest $request, CashIncentiveProgram $program)
    {
        $this->programService->updateProgram($program, $request->validated(), $request->user());

        return back()->with('success', "Program configuration updated successfully.");
    }

    public function destroy(CashIncentiveProgram $program)
    {
        if ($program->status !== 'draft') {
            return back()->withErrors(['error' => 'Only draft programs with no active releases can be deleted.']);
        }

        if ($program->releases()->where('status', 'released')->exists()) {
            return back()->withErrors(['error' => 'Cannot delete a program that has active or released cash disbursements.']);
        }

        $program->delete();

        return redirect()->route("{$this->area}.cash-incentives.index")
            ->with('success', "Program deleted successfully.");
    }
}
