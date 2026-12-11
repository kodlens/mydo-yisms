<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\CashIncentiveProgram;
use App\Models\CashIncentiveRelease;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Staff\StaffReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffReportController extends Controller
{
    public function __construct(
        protected StaffReportService $reportService
    ) {}

    /**
     * Inertia page for this console. The admin console extends this controller and
     * renders its own copies of the pages.
     */
    protected function page(string $name): string
    {
        return "staff/reports/staff-{$name}";
    }

    /**
     * Render the staff reports analytics & summary view.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        $reportData = $this->reportService->getReportsData($filters);

        return Inertia::render($this->page('reports-page'), [
            'reportData' => $reportData,
        ]);
    }

    /**
     * Return JSON for asynchronous updates or queries.
     */
    public function data(Request $request): JsonResponse
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        return response()->json($this->reportService->getReportsData($filters));
    }

    /**
     * Export reports to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        $type = $request->query('type', 'barangay');

        return $this->reportService->exportCsv($filters, $type);
    }

    /**
     * Printable list of youth registrations: when each youth applied, their status,
     * and when and by whom they were approved or rejected.
     * Optional filters: status (all, pending, approved, rejected), brgy_code, from, to (dates applied).
     */
    public function youthRegistrations(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
            'brgy_code' => ['nullable', 'string', 'exists:barangays,brgyCode'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $status = $validated['status'] ?? 'all';
        $brgyCode = $validated['brgy_code'] ?? null;
        $from = ! empty($validated['from']) ? Carbon::parse($validated['from'], 'Asia/Manila')->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse($validated['to'], 'Asia/Manila')->endOfDay() : null;

        // Every youth registration (SK official accounts excluded), filtered by barangay and date applied.
        $base = YouthProfile::query()
            ->where(fn ($q) => $q->where('role', 'youth')->orWhereNull('role'))
            ->when($brgyCode, fn ($q) => $q->where('brgyCode', $brgyCode))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to));

        $counts = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $youth = (clone $base)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['barangay:brgyCode,brgyDesc', 'approver:id,fname,lname', 'rejecter:id,fname,lname'])
            ->orderBy('created_at')
            ->get();

        $name = fn (?User $user) => $user ? trim("{$user->fname} {$user->lname}") : null;

        $records = $youth->map(fn (YouthProfile $y) => [
            'id' => $y->id,
            'reference_code' => $y->reference_code,
            'full_name' => trim(implode(' ', array_filter([
                $y->lname ? "{$y->lname}," : null,
                $y->fname,
                $y->mname,
                $y->suffix,
            ]))) ?: 'Unnamed Youth',
            'barangay' => $y->barangay?->brgyDesc ?? 'N/A',
            'status' => $y->status ?? 'pending',
            'applied_at' => $y->created_at?->toIso8601String(),
            'approved_at' => $y->approved_at?->toIso8601String(),
            'approved_by' => $name($y->approver),
            'rejected_at' => $y->rejected_at?->toIso8601String(),
            'rejected_by' => $name($y->rejecter),
            'rejection_reason' => $y->rejection_reason,
        ])->values();

        $staffUser = $request->user();
        $preparedBy = trim(implode(' ', array_filter([$staffUser?->fname, $staffUser?->mname, $staffUser?->lname])))
            ?: ($staffUser?->username ?? 'MYDO Officer');

        return Inertia::render($this->page('youth-registrations-print-page'), [
            'records' => $records,
            'counts' => [
                'all' => (int) $counts->sum(),
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'barangays' => Barangay::query()
                ->whereIn('brgyCode', YouthProfile::query()->whereNotNull('brgyCode')->distinct()->pluck('brgyCode'))
                ->orderBy('brgyDesc')
                ->get(['brgyCode', 'brgyDesc']),
            'filters' => [
                'status' => $status,
                'brgy_code' => $brgyCode,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'generatedAt' => now('Asia/Manila')->format('M d, Y h:i A'),
            'preparedBy' => $preparedBy,
        ]);
    }

    /**
     * Printable list of youth who received a cash incentive: when, how much, and from which program.
     * Optional filters: program_id, from, to (dates the cash was released).
     */
    public function cashIncentiveRecipients(Request $request): Response
    {
        $validated = $request->validate([
            'program_id' => ['nullable', 'integer', 'exists:cash_incentive_programs,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $programId = $validated['program_id'] ?? null;
        $from = ! empty($validated['from']) ? Carbon::parse($validated['from'], 'Asia/Manila')->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse($validated['to'], 'Asia/Manila')->endOfDay() : null;

        $releases = CashIncentiveRelease::query()
            ->where('status', 'released')
            ->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->when($from, fn ($q) => $q->where('actual_release_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('actual_release_date', '<=', $to))
            ->with(['program:id,code,title', 'beneficiary.youthProfile.barangay', 'releasedBy:id,fname,lname'])
            ->orderBy('actual_release_date')
            ->get();

        $records = $releases->map(function (CashIncentiveRelease $release) {
            $beneficiary = $release->beneficiary;
            $youth = $beneficiary?->youthProfile;

            return [
                'id' => $release->id,
                'reference_code' => $youth?->reference_code,
                'full_name' => trim(implode(' ', array_filter([
                    $youth?->lname ? "{$youth->lname}," : null,
                    $youth?->fname,
                    $youth?->mname,
                    $youth?->suffix,
                ]))) ?: 'Unknown Youth',
                'barangay' => $beneficiary?->historical_brgy_name ?: ($youth?->barangay?->brgyDesc ?? 'N/A'),
                'program_code' => $release->program?->code,
                'program_title' => $release->program?->title ?? 'N/A',
                'amount' => (float) $release->amount,
                'released_at' => $release->actual_release_date?->toIso8601String(),
                'acknowledgment_reference' => $release->acknowledgment_reference,
                'released_by' => $release->releasedBy
                    ? trim("{$release->releasedBy->fname} {$release->releasedBy->lname}")
                    : null,
            ];
        })->values();

        $staffUser = $request->user();
        $preparedBy = trim(implode(' ', array_filter([$staffUser?->fname, $staffUser?->mname, $staffUser?->lname])))
            ?: ($staffUser?->username ?? 'MYDO Staff Officer');

        return Inertia::render($this->page('cash-incentive-recipients-print-page'), [
            'records' => $records,
            'totalAmount' => (float) $releases->sum('amount'),
            'programs' => CashIncentiveProgram::query()
                ->orderByDesc('funding_year')
                ->orderBy('title')
                ->get(['id', 'code', 'title', 'funding_year']),
            'filters' => [
                'program_id' => $programId ? (int) $programId : null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'generatedAt' => now('Asia/Manila')->format('M d, Y h:i A'),
            'preparedBy' => $preparedBy,
        ]);
    }
}
